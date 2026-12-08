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

test('isPublicCallbackUrl rejects loopback, private, and reserved-local hosts but accepts public https', function (): void {
    expect(ArkeselConfig::isPublicCallbackUrl('https://ticketlab.app/api/sms/arkesel/callback'))
        ->toBeTrue()
        ->and(ArkeselConfig::isPublicCallbackUrl('http://sms.arkesel.com/callback'))
        ->toBeTrue()
        ->and(ArkeselConfig::isPublicCallbackUrl('http://127.0.0.1:8000/api/sms/arkesel/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('http://localhost/api/sms/arkesel/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('http://[::1]:8000/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('http://10.0.0.5/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('http://192.168.1.10/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('https://ticketlab.test/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('https://myhost.local/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('https://intranet/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl('ftp://ticketlab.app/callback'))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl(''))
        ->toBeFalse()
        ->and(ArkeselConfig::isPublicCallbackUrl(null))
        ->toBeFalse();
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
