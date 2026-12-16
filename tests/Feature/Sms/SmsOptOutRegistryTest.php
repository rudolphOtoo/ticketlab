<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\SmsOptOut;
use App\Services\Sms\SmsOptOutService;
use Illuminate\Database\UniqueConstraintViolationException;

it('records org and platform opt-outs idempotently and respects scope', function (): void {
    $service = app(SmsOptOutService::class);
    $organizationA = Organization::factory()->create();
    $organizationB = Organization::factory()->create();
    $customOrganization = Organization::factory()->create(['sms_uses_platform' => false]);

    expect($service->record($organizationA->id, '233244123456'))
        ->toBeTrue()
        ->and($service->record($organizationA->id, '233244123456'))
        ->toBeFalse()
        ->and($service->record(null, '233244123456'))
        ->toBeTrue()
        ->and($service->record(null, '233244123456'))
        ->toBeFalse();

    expect($service->isOptedOut('0244123456', $organizationA->id, true))
        ->toBeTrue()
        ->and($service->isOptedOut('0244123456', $organizationB->id, true))
        ->toBeTrue()
        ->and($service->isOptedOut('0244123456', $customOrganization->id, false))
        ->toBeFalse()
        ->and($service->isOptedOut('0244123456', $organizationA->id, false))
        ->toBeTrue()
        ->and($service->isOptedOut('0200000000', $organizationA->id, true))
        ->toBeFalse();
});

it('enforces unique org and platform phones in the database', function (): void {
    $organization = Organization::factory()->create();

    SmsOptOut::factory()->platform()->create(['phone' => '233244123456']);

    expect(fn() => SmsOptOut::factory()
        ->platform()
        ->create(['phone' => '233244123456']))->toThrow(UniqueConstraintViolationException::class);

    SmsOptOut::factory()->create([
        'organization_id' => $organization->id,
        'phone' => '233244123456',
    ]);

    expect(fn() => SmsOptOut::factory()->create([
        'organization_id' => $organization->id,
        'phone' => '233244123456',
    ]))
        ->toThrow(UniqueConstraintViolationException::class);
});
