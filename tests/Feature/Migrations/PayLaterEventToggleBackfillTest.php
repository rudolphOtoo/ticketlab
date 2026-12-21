<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('pay-later toggle migration backfills events with awaiting payment or custom template', function (): void {
    $migration = require
        database_path('migrations/2026_12_20_110000_add_pay_later_enabled_to_events_and_organizations.php');

    $migration->down();

    $now = now();
    $orgId = DB::table('organizations')->insertGetId([
        'name' => 'Org',
        'slug' => 'org-' . Str::lower(Str::random(6)),
        'status' => 'active',
        'status_changed_at' => $now,
        'subdivision_label' => 'Zone',
        'settings' => json_encode([]),
        'paystack_uses_platform' => true,
        'paystack_locked' => false,
        'sms_uses_platform' => true,
        'sms_locked' => false,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $event = static fn(string $slug, ?string $template): int => DB::table('events')->insertGetId([
        'organization_id' => $orgId,
        'title' => $slug,
        'slug' => $slug,
        'description' => null,
        'banner_path' => null,
        'venue' => 'Hall',
        'start_at' => $now,
        'end_at' => $now->copy()->addDay(),
        'status' => 'published',
        'is_public' => true,
        'customization' => null,
        'sms_pay_later_template' => $template,
        'sms_paid_template' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $awaitingEvent = $event('awaiting', null);
    $templateEvent = $event('template', 'Custom {{event_title}}');
    $plainEvent = $event('plain', null);

    DB::table('orders')->insert([
        'organization_id' => $orgId,
        'user_id' => null,
        'subdivision_id' => null,
        'reservation_id' => null,
        'reference' => 'ORD1',
        'customer_name' => 'A',
        'customer_email' => 'a@example.com',
        'customer_phone' => '0244000000',
        'gross_amount' => 100,
        'net_amount' => 100,
        'fee_amount' => 0,
        'discount_amount' => 0,
        'original_gross_amount' => 100,
        'offer_id' => null,
        'currency' => 'GHS',
        'payment_method' => 'mobile_money',
        'payment_status' => OrderStatus::AwaitingPayment->value,
        'paid_at' => null,
        'metadata' => json_encode(['event_id' => $awaitingEvent, 'registration_mode' => 'pay_later']),
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $migration->up();

    expect(DB::table('events')->where('id', $awaitingEvent)->value('pay_later_enabled'))->toBeTruthy();
    expect(DB::table('events')->where('id', $templateEvent)->value('pay_later_enabled'))->toBeTruthy();
    expect(DB::table('events')->where('id', $plainEvent)->value('pay_later_enabled'))->toBeTruthy();
    expect(DB::table('organizations')->where('id', $orgId)->value('pay_later_enabled'))->toBeTruthy();
});
