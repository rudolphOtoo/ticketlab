<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Public\EventShow;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\TicketType;
use App\Services\Payment\OrderFulfillmentException;
use App\Services\Payment\PaystackGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->org = Organization::factory()->create(['slug' => 'gmsu']);
    $this->zone = payable_zone($this->org, 'Kumasi');
    $event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'slug' => 'convention',
        'status' => 'published',
    ]);
    $this->tier = TicketType::factory()->create([
        'event_id' => $event->id,
        'price' => 100,
        'total_capacity' => 10,
        'available_quantity' => 10,
    ]);

    // A buyer opened Paystack (2 seats held), then closed the browser: no webhook ever arrived.
    Livewire::test(EventShow::class, ['org_slug' => 'gmsu', 'event_slug' => 'convention'])
        ->set('ticketTypeId', $this->tier->id)
        ->set('subdivisionId', $this->zone->id)
        ->set('quantity', 2)
        ->set('customerName', 'Ama Mensah')
        ->set('customerEmail', 'ama@example.com')
        ->set('customerPhone', '0244000000')
        ->set('customerPhoneConfirmation', '0244000000')
        ->checkoutAsShown()
        ->assertHasNoErrors();

    $this->order = Order::query()->sole();
    expect($this->tier->fresh()->available_quantity)->toBe(8);
});

/**
 * Paystack's verify answer for the order, with the given status (and overrides).
 *
 * @param array<string, mixed> $overrides
 */
function paystack_verifies(Order $order, string $status, array $overrides = [], ?Closure $before = null): void
{
    Http::fake(['api.paystack.co/transaction/verify/*' => static function () use (
        $order,
        $status,
        $overrides,
        $before,
    ) {
        $before?->__invoke();

        return Http::response([
            'status' => true,
            'data' => [
                'reference' => $order->gatewayReference(),
                'status' => $status,
                'amount' => $order->gross_pesewas,
                'currency' => 'GHS',
                'channel' => 'mobile_money',
                ...paystack_routing($order),
                ...$overrides,
            ],
        ]);
    }]);
}

function verify_calls(): int
{
    return Http::recorded(static fn(Request $request): bool => str_contains(
        $request->url(),
        '/transaction/verify/',
    ))->count();
}

test('it runs on every scheduler call (every 5 minutes), executing, for orders pending 10 minutes', function (): void {
    $task = app(App\Services\Scheduler\Tasks\ReconcilePendingPayments::class);
    paystack_verifies($this->order, 'success');

    expect(App\Services\Scheduler\SchedulerRunner::TASKS)->toContain($task::class)->and($task->isDue())->toBeFalse();

    $this->travel(11)->minutes();
    $result = $task->run(Carbon\CarbonImmutable::now()->addSeconds(12));

    // Not a dry run: the payment is confirmed.
    expect($result->counts)
        ->toBe(['confirmed' => 1])
        ->and($this->order->fresh()->payment_status)
        ->toBe(OrderStatus::Paid);
});

test('orders newer than --older-than are not touched and Paystack is not asked', function (): void {
    $this->travel(5)->minutes();
    paystack_verifies($this->order, 'success');

    $this->artisan('payments:reconcile-pending', ['--older-than' => 10, '--execute' => true])->assertSuccessful();

    expect(verify_calls())->toBe(0)->and($this->order->fresh()->payment_status)->toBe(OrderStatus::Pending);
});

test('the dry run reports what it would do and changes nothing', function (): void {
    $this->travel(11)->minutes();
    paystack_verifies($this->order, 'success');

    $this
        ->artisan('payments:reconcile-pending')
        ->expectsOutputToContain('confirm and issue passes')
        ->expectsOutputToContain('Dry run: nothing was changed')
        ->assertSuccessful();

    expect($this->order->fresh()->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($this->order->attendees()->count())
        ->toBe(0);
});

test('a payment Paystack confirms is settled exactly like the webhook would, once', function (): void {
    $this->travel(11)->minutes();
    paystack_verifies($this->order, 'success');

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('confirmed (2 pass(es))')
        ->assertSuccessful();
    $this->artisan('payments:reconcile-pending', ['--execute' => true])->assertSuccessful();

    expect($this->order->fresh()->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and($this->order->attendees()->count())
        ->toBe(2)
        ->and($this->order->attendees()->pluck('subdivision_id')->unique()->all())
        ->toBe([$this->zone->id])
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(8);
});

test('a confirmed payment with the wrong amount or payout account is held for review, not issued', function (array $overrides): void {
    $this->travel(11)->minutes();
    paystack_verifies($this->order, 'success', $overrides);

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('held for review')
        ->assertSuccessful();

    expect($this->order->fresh()->payment_status)
        ->toBe(OrderStatus::RequiresReview)
        ->and($this->order->attendees()->count())
        ->toBe(0);
})->with([
    'short paid' => [['amount' => 100]],
    'other subaccount' => [['subaccount' => ['subaccount_code' => 'ACCT_someoneelse1']]],
]);

test('failed and abandoned payments close the order and release its seats', function (
    string $paystackStatus,
    OrderStatus $expected,
): void {
    $this->travel(11)->minutes();
    paystack_verifies($this->order, $paystackStatus);

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('2 seat(s) released')
        ->assertSuccessful();

    expect($this->order->fresh()->payment_status)
        ->toBe($expected)
        ->and($this->order->fresh()->reservation->status)
        ->toBe(ReservationStatus::Released)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(10);
})->with([
    'failed' => ['failed', OrderStatus::Failed],
    'abandoned' => ['abandoned', OrderStatus::Cancelled],
]);

test('an order Paystack never saw is kept while its seat hold is live, then closed', function (): void {
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response([
        'status' => false,
        'message' => 'Transaction reference not found',
    ], 404)]);

    $this->travel(11)->minutes();
    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('seat hold still live')
        ->assertSuccessful();
    expect($this->order->fresh()->payment_status)->toBe(OrderStatus::Pending);

    $this->travel(10)->minutes();
    $this->artisan('payments:reconcile-pending', ['--execute' => true])->assertSuccessful();
    expect($this->order->fresh()->payment_status)
        ->toBe(OrderStatus::Cancelled)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(10);
});

/**
 * Turn the startup order into a pending pay-later registration with a stale payment attempt and questionnaire answers.
 */
function make_pay_later_order(Order $order): Order
{
    $order->forceFill([
        'metadata' => [
            ...($order->metadata ?? []),
            'registration_mode' => 'pay_later',
            'pay_later_fingerprint' => 'fingerprint-abc',
            'pay_later_requested_at' => now()->subMinutes(20)->format(DATE_ATOM),
            'reservation_id' => $order->reservation_id,
            'reservation_expires_at' => $order->reservation?->expires_at?->toIso8601String(),
            'payment_started_at' => now()->format(DATE_ATOM),
            'paystack' => [
                'reference' => $order->reference,
                'access_code' => 'access_test_123',
                'attempt' => 1,
                'initialized_at' => now()->format(DATE_ATOM),
            ],
            'questionnaire_answers' => ['shirt_size' => 'M', 'diet' => 'veg'],
        ],
    ])->save();

    return $order->refresh();
}

test('failed, abandoned, and reversed pay-later payments reopen the saved registration once', function (string $paystackStatus): void {
    $order = make_pay_later_order($this->order);
    $hold = $order->reservation;
    $this->travel(11)->minutes();
    paystack_verifies($order, $paystackStatus);

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('reopened as awaiting_payment, 2 seat(s) released')
        ->assertSuccessful();

    $order->refresh();

    expect($order->payment_status)
        ->toBe(OrderStatus::AwaitingPayment)
        ->and($order->reservation_id)
        ->toBeNull()
        ->and($order->customer_name)
        ->toBe('Ama Mensah')
        ->and($order->metadata['registration_mode'] ?? null)
        ->toBe('pay_later')
        ->and($order->metadata['pay_later_fingerprint'] ?? null)
        ->toBe('fingerprint-abc')
        ->and((int) ($order->metadata['ticket_type_id'] ?? 0))
        ->toBe($this->tier->id)
        ->and((int) ($order->metadata['quantity'] ?? 0))
        ->toBe(2)
        ->and($order->metadata['questionnaire_answers'] ?? null)
        ->toBe(['shirt_size' => 'M', 'diet' => 'veg'])
        ->and(array_key_exists('paystack', $order->metadata))
        ->toBeFalse()
        ->and(array_key_exists('reservation_id', $order->metadata))
        ->toBeFalse()
        ->and(array_key_exists('reservation_expires_at', $order->metadata))
        ->toBeFalse()
        ->and(array_key_exists('payment_started_at', $order->metadata))
        ->toBeFalse()
        ->and($hold->fresh()->status)
        ->toBe(ReservationStatus::Released)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(10);

    // A second run ignores the reopened registration and does not restock again.
    $this->artisan('payments:reconcile-pending', ['--execute' => true])->assertSuccessful();

    expect(verify_calls())
        ->toBe(1)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(10)
        ->and($hold->fresh()->status)
        ->toBe(ReservationStatus::Released);
})->with(['failed', 'abandoned', 'reversed']);

test('a pay-later registration unknown to Paystack reopens once its seat hold has lapsed', function (): void {
    $order = make_pay_later_order($this->order);
    $hold = $order->reservation;
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response([
        'status' => false,
        'message' => 'Transaction reference not found',
    ], 404)]);

    $this->travel(16)->minutes();

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('reopened as awaiting_payment, 2 seat(s) released')
        ->assertSuccessful();

    expect($order->fresh()->payment_status)
        ->toBe(OrderStatus::AwaitingPayment)
        ->and($order->fresh()->reservation_id)
        ->toBeNull()
        ->and($hold->fresh()->status)
        ->toBe(ReservationStatus::Released)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(10);
});

test('the dry run reports that it would reopen a pay-later registration and changes nothing', function (): void {
    $order = make_pay_later_order($this->order);
    $hold = $order->reservation;
    $this->travel(11)->minutes();
    paystack_verifies($order, 'failed');

    $this
        ->artisan('payments:reconcile-pending')
        ->expectsOutputToContain('reopen as awaiting_payment and release seats')
        ->expectsOutputToContain('Dry run: nothing was changed')
        ->assertSuccessful();

    $order->refresh();

    expect($order->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($order->reservation_id)
        ->toBe($hold->id)
        ->and($order->metadata['paystack']['reference'] ?? null)
        ->toBe($order->reference)
        ->and($hold->fresh()->status)
        ->toBe(ReservationStatus::Active)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(8);
});

test('a late charge.success after a pay-later revert is held for review and issues no passes', function (): void {
    $order = make_pay_later_order($this->order);
    $this->travel(11)->minutes();
    paystack_verifies($order, 'abandoned');

    $this->artisan('payments:reconcile-pending', ['--execute' => true])->assertSuccessful();

    $reverted = $order->fresh();
    expect($reverted->payment_status)->toBe(OrderStatus::AwaitingPayment);

    Log::spy();
    $lateReference = $order->reference;

    expect(function () use ($reverted, $lateReference): void {
        app(PaystackGateway::class)->handleChargeSuccess([
            'reference' => $lateReference,
            'status' => 'success',
            'amount' => $reverted->gross_pesewas,
            'currency' => 'GHS',
            'channel' => 'mobile_money',
            ...paystack_routing($reverted),
        ]);
    })->toThrow(OrderFulfillmentException::class);

    $reverted->refresh();

    expect($reverted->payment_status)
        ->toBe(OrderStatus::RequiresReview)
        ->and($reverted->attendees()->count())
        ->toBe(0)
        ->and($reverted->metadata['requires_manual_review'] ?? null)
        ->toBeTrue()
        ->and($reverted->metadata['payment_reference'] ?? null)
        ->toBe($lateReference)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(10);

    Log::shouldHaveReceived('critical')
        ->withArgs(
            static fn(string $message, array $context): bool => (
                $message === 'Payment fulfilment was blocked and requires manual review.'
                && ($context['order_reference'] ?? null) === $order->reference
                && ($context['payment_reference'] ?? null) === $lateReference
            ),
        )
        ->once();
});

test('a pay-later order that started a new attempt while reconcile was checking is left as is', function (): void {
    $order = make_pay_later_order($this->order);
    $oldHold = $order->reservation;
    $this->travel(11)->minutes();

    paystack_verifies($order, 'abandoned', before: static function () use ($order): void {
        $newHold = App\Models\Reservation::factory()->create([
            'organization_id' => $order->organization_id,
            'ticket_type_id' => $order->metadata['ticket_type_id'],
            'subdivision_id' => $order->subdivision_id,
            'quantity' => 2,
            'expires_at' => now()->addMinutes(15),
        ]);

        $order->forceFill([
            'reservation_id' => $newHold->id,
            'metadata' => [
                ...($order->metadata ?? []),
                'reservation_id' => $newHold->id,
                'paystack' => [
                    'reference' => $order->reference . '.2',
                    'access_code' => 'access_test_456',
                    'attempt' => 2,
                ],
            ],
        ])->save();
    });

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('order changed elsewhere')
        ->assertSuccessful();

    $fresh = $order->fresh();

    expect($fresh->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($fresh->reservation_id)
        ->not
        ->toBe($oldHold->id)
        ->and($fresh->metadata['paystack']['reference'] ?? null)
        ->toBe($order->reference . '.2')
        ->and($oldHold->fresh()->status)
        ->toBe(ReservationStatus::Active);
});

test('an unreachable Paystack leaves the order for the next run', function (): void {
    Http::fake(['api.paystack.co/transaction/verify/*' => static fn() => throw new ConnectionException('timed out')]);
    $this->travel(11)->minutes();

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('try next run')
        ->assertSuccessful();

    expect($this->order->fresh()->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(8);
});

test('a webhook that lands while reconcile is confirming the same order issues the passes only once', function (): void {
    $this->travel(11)->minutes();
    $order = $this->order;

    // Paystack's webhook arrives between reconcile's read and its write.
    paystack_verifies($order, 'success', [], before: static function () use ($order): void {
        app(PaystackGateway::class)->handleChargeSuccess([
            'reference' => $order->gatewayReference(),
            'status' => 'success',
            'amount' => $order->gross_pesewas,
            'currency' => 'GHS',
            ...paystack_routing($order),
        ]);
    });

    $this->artisan('payments:reconcile-pending', ['--execute' => true])->assertSuccessful();

    expect($order->fresh()->payment_status)->toBe(OrderStatus::Paid)->and($order->attendees()->count())->toBe(2);
});

test('a webhook that confirms payment while reconcile is releasing the order wins, and no seats are released', function (): void {
    $this->travel(11)->minutes();
    $order = $this->order;

    // Paystack still said "abandoned" when asked, but the buyer's retry was confirmed by the webhook just after.
    paystack_verifies($order, 'abandoned', [], before: static function () use ($order): void {
        app(PaystackGateway::class)->handleChargeSuccess([
            'reference' => $order->gatewayReference(),
            'status' => 'success',
            'amount' => $order->gross_pesewas,
            'currency' => 'GHS',
            ...paystack_routing($order),
        ]);
    });

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('already settled elsewhere')
        ->assertSuccessful();

    expect($order->fresh()->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and($order->attendees()->count())
        ->toBe(2)
        ->and($this->tier->fresh()->available_quantity)
        ->toBe(8);
});

/**
 * Extra pending orders of the same buyer flow, created directly (each with its own seat hold).
 */
function more_pending_orders(object $test, int $count): void
{
    foreach (range(1, $count) as $n) {
        $hold = App\Models\Reservation::factory()->create([
            'organization_id' => $test->org->id,
            'ticket_type_id' => $test->tier->id,
            'subdivision_id' => $test->zone->id,
            'expires_at' => now()->addMinutes(15),
        ]);
        Order::factory()->create([
            'organization_id' => $test->org->id,
            'subdivision_id' => $test->zone->id,
            'reservation_id' => $hold->id,
            'created_at' => now()->addSeconds($n),
        ]);
    }
}

test('one run handles at most the configured batch, oldest first; the rest wait for the next run', function (): void {
    config(['scheduler.reconcile.batch_size' => 2]);
    more_pending_orders($this, 2);
    $this->travel(30)->minutes();
    Http::fake(['api.paystack.co/transaction/verify/*' => Http::response([
        'status' => true,
        'data' => ['status' => 'ongoing'],
    ])]);

    $this->artisan('payments:reconcile-pending', ['--execute' => true])->assertSuccessful();

    expect(verify_calls())->toBe(2);
    Http::assertSent(fn(Request $request): bool => str_ends_with(
        $request->url(),
        rawurlencode($this->order->gatewayReference()),
    ));
});

test('a run stops when its time budget is used up and leaves the rest for the next run', function (): void {
    config(['scheduler.reconcile.time_budget_seconds' => 15]);
    more_pending_orders($this, 3);
    $this->travel(30)->minutes();

    // Each Paystack answer takes 10 seconds: two orders fit in 15 s, the remaining two wait.
    Http::fake(['api.paystack.co/transaction/verify/*' => function () {
        $this->travel(10)->seconds();

        return Http::response(['status' => true, 'data' => ['status' => 'ongoing']]);
    }]);

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('Time budget reached; 2 order(s) wait for the next run.')
        ->assertSuccessful();

    expect(verify_calls())->toBe(2);
});

test('a run is skipped while another holds the reconciliation lock', function (): void {
    $this->travel(11)->minutes();
    paystack_verifies($this->order, 'success');
    $lock = Illuminate\Support\Facades\Cache::store('database')->lock('payments:reconcile-pending', 600);
    expect($lock->get())->toBeTrue();

    $this
        ->artisan('payments:reconcile-pending', ['--execute' => true])
        ->expectsOutputToContain('Another reconciliation run is in progress')
        ->assertSuccessful();

    expect(verify_calls())->toBe(0)->and($this->order->fresh()->payment_status)->toBe(OrderStatus::Pending);

    $lock->release();
    $this->artisan('payments:reconcile-pending', ['--execute' => true])->assertSuccessful();
    expect($this->order->fresh()->payment_status)->toBe(OrderStatus::Paid);
});
