<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Services\Scheduler\SchedulerRunner;
use App\Services\Scheduler\Tasks\CleanupStalePayLater;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

function make_cleanup_order(
    OrderStatus $status = OrderStatus::AwaitingPayment,
    int $daysOld = 31,
    array $metadata = ['registration_mode' => 'pay_later', 'quantity' => 1],
): Order {
    $organization = Organization::factory()->create();
    $order = Order::factory()->create([
        'organization_id' => $organization->id,
        'subdivision_id' => null,
        'payment_status' => $status,
        'metadata' => $metadata,
    ]);
    Order::query()
        ->whereKey($order->id)
        ->update(['created_at' => now()->subDays($daysOld)]);

    return $order->fresh();
}

test('stale awaiting pay-later registrations are cancelled and keep their data', function (): void {
    $order = make_cleanup_order();

    $this->artisan('payments:cleanup-pay-later')->assertSuccessful();

    expect($order->fresh()->payment_status)
        ->toBe(OrderStatus::Cancelled)
        ->and($order->fresh()->metadata['registration_mode'])
        ->toBe('pay_later')
        ->and($order->fresh()->metadata['quantity'])
        ->toBe(1);
});

test('fresh, live-payment, paid, review, and non-pay-later orders are untouched', function (): void {
    $freshAwaiting = make_cleanup_order(OrderStatus::AwaitingPayment, 2);
    $pending = make_cleanup_order(OrderStatus::Pending, 31);
    $paid = make_cleanup_order(OrderStatus::Paid, 31);
    $review = make_cleanup_order(OrderStatus::RequiresReview, 31);
    $nonPayLater = make_cleanup_order(OrderStatus::AwaitingPayment, 31, ['registration_mode' => 'normal']);

    $this->artisan('payments:cleanup-pay-later')->assertSuccessful();

    expect($freshAwaiting->fresh()->payment_status)
        ->toBe(OrderStatus::AwaitingPayment)
        ->and($pending->fresh()->payment_status)
        ->toBe(OrderStatus::Pending)
        ->and($paid->fresh()->payment_status)
        ->toBe(OrderStatus::Paid)
        ->and($review->fresh()->payment_status)
        ->toBe(OrderStatus::RequiresReview)
        ->and($nonPayLater->fresh()->payment_status)
        ->toBe(OrderStatus::AwaitingPayment);
});

test('dry run reports without cancelling', function (): void {
    $order = make_cleanup_order();

    $this
        ->artisan('payments:cleanup-pay-later', ['--dry-run' => true])
        ->expectsOutput('Dry run: would cancel 1 stale pay-later registration(s).')
        ->assertSuccessful();

    expect($order->fresh()->payment_status)->toBe(OrderStatus::AwaitingPayment);
});

test('batch size and time budget are respected', function (): void {
    config()->set('scheduler.cleanup_pay_later.batch_size', 2);
    $orders = collect(range(1, 3))->map(static fn(): Order => make_cleanup_order());
    $task = app(CleanupStalePayLater::class);

    $result = $task->run(CarbonImmutable::now()->addSeconds(5));

    expect($result->counts['cancelled'])
        ->toBe(2)
        ->and(Order::query()->where('payment_status', OrderStatus::Cancelled->value)->count())
        ->toBe(2)
        ->and(Order::query()->where('payment_status', OrderStatus::AwaitingPayment->value)->count())
        ->toBe(1)
        ->and($orders->first()->fresh()->payment_status)
        ->toBe(OrderStatus::Cancelled);

    $expired = $task->cleanup(CarbonImmutable::now()->subSecond());

    expect($expired['cancelled'])
        ->toBe(0)
        ->and($expired['waiting'])
        ->toBe(1)
        ->and(Order::query()->where('payment_status', OrderStatus::AwaitingPayment->value)->count())
        ->toBe(1);
});

test('task due check and shared lock behavior are enforced', function (): void {
    $task = app(CleanupStalePayLater::class);

    expect(SchedulerRunner::TASKS)->toContain(CleanupStalePayLater::class)->and($task->isDue())->toBeFalse();

    $order = make_cleanup_order();
    expect($task->isDue())->toBeTrue();

    $store = Cache::store((string) config('scheduler.lock_store'))->getStore();
    $lock = $store->lock(CleanupStalePayLater::LOCK, 60);
    expect($lock->get())->toBeTrue();

    try {
        $this->artisan('payments:cleanup-pay-later')->assertSuccessful();
        expect($order->fresh()->payment_status)->toBe(OrderStatus::AwaitingPayment);
    } finally {
        $lock->release();
    }
});
