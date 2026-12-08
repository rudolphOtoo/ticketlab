<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Services\Sms\Arkesel\ArkeselConfig;
use Tests\TestCase;

uses(TestCase::class);

test('validateSenderId enforces strict 11-char alphanumeric rules without truncation', function (): void {
    expect(ArkeselConfig::validateSenderId('TicketLab'))
        ->toBeNull()
        ->and(ArkeselConfig::validateSenderId('ElevenChars'))
        ->toBeNull()
        ->and(ArkeselConfig::validateSenderId(''))
        ->toBe('SMS sender ID is required.')
        ->and(ArkeselConfig::validateSenderId('   '))
        ->toBe('SMS sender ID is required.')
        ->and(ArkeselConfig::validateSenderId('TwelveChars1'))
        ->toBe('SMS sender ID must be 11 characters or fewer.')
        ->and(ArkeselConfig::validateSenderId('Bad-Sender'))
        ->toContain('alphanumeric')
        ->and(ArkeselConfig::validateSenderId('Bad Sender'))
        ->toContain('alphanumeric');
});

test('computeSmsKeyFingerprint produces deterministic sha256 and invalidates on key or sender change', function (): void {
    $org = new Organization();
    $org->forceFill([
        'sms_uses_platform' => false,
        'sms_api_key' => 'ark_key_123456',
        'sms_sender_id' => 'PerezDome',
    ]);

    $fp = $org->computeSmsKeyFingerprint();
    expect($fp)->toBe(hash('sha256', 'ark_key_123456|PerezDome'));

    $org->forceFill(['sms_verified_key' => $fp]);
    expect($org->isSmsVerified())->toBeTrue();

    // Changing sender ID invalidates immediately
    $org->forceFill(['sms_sender_id' => 'Perez2']);
    expect($org->isSmsVerified())->toBeFalse();

    // Restoring sender ID and changing key invalidates immediately
    $org->forceFill(['sms_sender_id' => 'PerezDome', 'sms_api_key' => 'ark_key_rotated']);
    expect($org->isSmsVerified())->toBeFalse();
});
