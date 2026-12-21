<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Jobs\SendPayLaterRegistrationSms;
use App\Jobs\SendTicketSms;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\TicketType;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Services\Sms\OrderSmsNotifier;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->org = Organization::factory()->create(['name' => 'Charis Ministries', 'sms_uses_platform' => true]);
    $this->event = Event::factory()->create([
        'organization_id' => $this->org->id,
        'title' => 'Praise Summit',
    ]);
    $this->tier = TicketType::factory()->create(['event_id' => $this->event->id]);
});

test('pay-later default template renders required fields', function (): void {
    Carbon::setTestNow('2026-12-20 10:00:00');
    config()->set('payments.pay_later.stale_after_days', 5);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TL-REF-1',
        'verification_code' => 'REG12345',
        'gross_amount' => 150,
        'currency' => 'GHS',
        'payment_status' => OrderStatus::AwaitingPayment,
        'metadata' => ['event_title' => 'Praise Summit', 'event_id' => $this->event->id],
    ]);

    $message = OrderSmsNotifier::payLaterMessage($order, 'Praise Summit', null);

    expect($message)->toBe(
        "Praise Summit\nReg No: REG12345\nStatus: UNPAID\nFee Due: GHS 150.00\nPay by 25 Dec 2026: "
        . route('public.tickets.show', ['order' => 'TL-REF-1'])
        . "\nThank you.",
    );
});

test('custom pay-later template keeps a literal Note line and blank lines', function (): void {
    $this->event->update([
        'sms_pay_later_template' => "Hi {{event_title}}\nNote:\n\nPay {{currency}} {{fee}}",
    ]);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TL-REF-NOTE',
        'verification_code' => 'NOTE1234',
        'gross_amount' => 10,
        'currency' => 'GHS',
        'payment_status' => OrderStatus::AwaitingPayment,
        'metadata' => ['event_id' => $this->event->id],
    ]);

    $message = OrderSmsNotifier::payLaterMessage($order, null, $this->event);

    expect($message)->toBe("Hi Praise Summit\nNote:\n\nPay GHS 10.00");
});

test('render drops lines that an empty placeholder leaves bare and keeps unknown placeholders', function (): void {
    $message = OrderSmsNotifier::render(
        "Note:\nPasses: {{passes}}\nUnknown: {{nope}}\n\nBye",
        ['passes' => ''],
    );

    expect($message)->toBe("Note:\nUnknown: {{nope}}\n\nBye");
});

test('template placeholders that belong to the other message type stay unchanged', function (): void {
    $this->event->update([
        'sms_pay_later_template' => 'Pay later {{passes}}',
        'sms_paid_template' => 'Paid by {{pay_deadline}}',
    ]);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TL-REF-MIX',
        'gross_amount' => 10,
        'currency' => 'GHS',
        'payment_status' => OrderStatus::AwaitingPayment,
        'metadata' => ['event_id' => $this->event->id],
    ]);

    expect(OrderSmsNotifier::payLaterMessage($order, null, $this->event))->toBe('Pay later {{passes}}');
    expect(OrderSmsNotifier::paidMessage($order, 1, $this->event))->toBe('Paid by {{pay_deadline}}');
});

test('pay-later uses per-event template override', function (): void {
    $this->event->update([
        'sms_pay_later_template' => 'Hi {{event_title}} {{reg_no}} pay {{currency}} {{fee}} by {{pay_deadline}} {{link}}',
    ]);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TL-REF-2',
        'verification_code' => 'CODE99',
        'gross_amount' => 99.5,
        'currency' => 'GHS',
        'payment_status' => OrderStatus::AwaitingPayment,
        'metadata' => ['event_id' => $this->event->id],
    ]);

    $message = OrderSmsNotifier::payLaterMessage($order, null, $this->event);

    expect($message)
        ->toContain('Hi Praise Summit CODE99 pay GHS 99.50 by')
        ->toContain(route('public.tickets.show', ['order' => 'TL-REF-2']));
});

test('pay-later job uses saved template and not legacy hardcoded format', function (): void {
    config()->set('sms.enabled', true);
    $this->event->update([
        'sms_pay_later_template' => "CONNEXIONAL PRAYER CONF.\nReg No: {{reg_no}}\nStatus: UNPAID\nFee Due: {{currency}} {{fee}}\nPay by 1 Jan 2027: {{link}}\nThank you.",
    ]);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TKT-CZR4G9MEPQXB',
        'verification_code' => '5A89N4UA',
        'gross_amount' => 51,
        'currency' => 'GHS',
        'payment_status' => OrderStatus::AwaitingPayment,
        'customer_phone' => '233244000111',
        'metadata' => ['event_id' => $this->event->id],
    ]);

    $mockGateway = Mockery::mock(SmsGatewayInterface::class);
    $mockGateway->shouldReceive('isEnabled')->andReturn(true);
    $mockGateway
        ->shouldReceive('send')
        ->once()
        ->withArgs(static function (string $phone, string $body): bool {
            return (
                $phone === '233244000111'
                && str_contains($body, "CONNEXIONAL PRAYER CONF.\nReg No: 5A89N4UA\nStatus: UNPAID")
                && str_contains($body, 'Fee Due: GHS 51.00')
                && str_contains(
                    $body,
                    'Pay by 1 Jan 2027: ' . route('public.tickets.show', ['order' => 'TKT-CZR4G9MEPQXB']),
                )
                && !str_contains($body, 'TicketLab:')
                && !str_contains($body, 'Pay here:')
            );
        })
        ->andReturn(true);
    app()->instance(SmsGatewayInterface::class, $mockGateway);

    new SendPayLaterRegistrationSms($order->id)->handle($mockGateway, app(OrderSmsNotifier::class));

    expect($order->fresh()->metadata['pay_later_sms_sent_at'] ?? null)->not->toBeNull();
});

test('blank event template falls back to default', function (): void {
    $this->event->update(['sms_paid_template' => "   \n  "]);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TL-REF-3',
        'verification_code' => 'ABCD2345',
        'metadata' => ['event_title' => 'Praise Summit'],
    ]);

    $message = OrderSmsNotifier::paidMessage($order, 2, $this->event);

    expect($message)->toContain('Praise Summit')->toContain('ABCD2345')->toContain('2 pass(es)');
});

test('paid sms uses per-event template override', function (): void {
    config()->set('sms.enabled', true);
    $this->event->update(['sms_paid_template' => 'Paid {{event_title}} {{reg_no}} {{passes}} {{link}}']);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TL-REF-4',
        'verification_code' => 'REGPAID',
        'customer_phone' => '233244998877',
        'metadata' => ['event_id' => $this->event->id, 'event_title' => 'Praise Summit'],
    ]);
    Attendee::factory()->create([
        'organization_id' => $this->org->id,
        'order_id' => $order->id,
        'ticket_type_id' => $this->tier->id,
    ]);

    $mockGateway = Mockery::mock(SmsGatewayInterface::class);
    $mockGateway->shouldReceive('isEnabled')->andReturn(true);
    $mockGateway
        ->shouldReceive('send')
        ->once()
        ->withArgs(
            static fn(string $phone, string $body): bool => (
                $phone === '233244998877'
                && $body
                === 'Paid Praise Summit REGPAID 1 pass(es) ' . route('public.tickets.show', ['order' => 'TL-REF-4'])
            ),
        )
        ->andReturn(true);
    app()->instance(SmsGatewayInterface::class, $mockGateway);

    new SendTicketSms($order->id)->handle($mockGateway, app(OrderSmsNotifier::class));
});

test('pay-later sms job uses per-event template override and preserves claim behavior', function (): void {
    config()->set('sms.enabled', true);
    $this->event->update(['sms_pay_later_template' => 'Unpaid {{event_title}} {{reg_no}} {{fee}} {{link}}']);

    $order = Order::factory()->create([
        'organization_id' => $this->org->id,
        'reference' => 'TL-REF-5',
        'verification_code' => 'REGPAY',
        'customer_phone' => '233244998877',
        'gross_amount' => 10,
        'currency' => 'GHS',
        'payment_status' => OrderStatus::AwaitingPayment,
        'metadata' => ['event_id' => $this->event->id, 'event_title' => 'Praise Summit'],
    ]);

    $mockGateway = Mockery::mock(SmsGatewayInterface::class);
    $mockGateway->shouldReceive('isEnabled')->andReturn(true);
    $mockGateway
        ->shouldReceive('send')
        ->once()
        ->withArgs(
            static fn(string $phone, string $body): bool => $phone === '233244998877'
            && str_contains($body, 'Unpaid Praise Summit REGPAY 10.00'),
        )
        ->andReturn(true);

    $job = new SendPayLaterRegistrationSms($order->id);
    $job->handle($mockGateway, app(OrderSmsNotifier::class));
    $job->handle($mockGateway, app(OrderSmsNotifier::class));

    expect($order->fresh()->metadata['pay_later_sms_sent_at'] ?? null)->not->toBeNull();
});
