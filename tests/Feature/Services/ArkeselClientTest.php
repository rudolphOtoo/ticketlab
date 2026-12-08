<?php

declare(strict_types=1);

use App\Services\Sms\Arkesel\ArkeselClient;
use App\Services\Sms\Arkesel\ArkeselConfig;
use Illuminate\Support\Facades\Http;

function testArkeselConfig(bool $dryRun = false, string $callbackUrl = 'https://example.com/callback'): ArkeselConfig
{
    return new ArkeselConfig(apiKey: 'test-key', senderId: 'TicketLab', webhookSecret: '', options: [
        'base_url' => 'https://sms.arkesel.com/api/v2',
        'sandbox' => false,
        'dry_run' => $dryRun,
        'timeout' => 10,
        'rate_per_minute' => 60,
        'chunk_size' => 100,
        'daily_limit' => 500,
        'max_recipients_per_request' => 100,
        'callback_url' => $callbackUrl,
    ]);
}

it('sends Arkesel v2 SMS payload with api-key header', function (): void {
    Http::fake([
        'https://sms.arkesel.com/api/v2/sms/send' => Http::response([
            'status' => 'success',
            'data' => [['recipient' => '233244123456', 'id' => 'sms_123']],
        ], 200),
    ]);

    $result = new ArkeselClient()->send(testArkeselConfig(), 'Hello there', ['0244123456']);

    expect($result->successful)->toBeTrue()->and($result->messageIdFor('233244123456'))->toBe('sms_123');

    Http::assertSent(function ($request): bool {
        return (
            $request->url() === 'https://sms.arkesel.com/api/v2/sms/send'
            && $request->hasHeader('api-key', 'test-key')
            && $request['sender'] === 'TicketLab'
            && $request['recipients'] === ['233244123456']
            && $request['message'] === 'Hello there'
            && $request['callback_url'] === 'https://example.com/callback'
        );
    });
});

it('omits a loopback callback url instead of letting Arkesel reject the local send', function (): void {
    Http::fake([
        'https://sms.arkesel.com/api/v2/sms/send' => Http::response([
            'status' => 'success',
            'data' => [['recipient' => '233244123456', 'id' => 'sms_local']],
        ], 200),
    ]);

    $config = testArkeselConfig(callbackUrl: 'http://127.0.0.1:8000/api/sms/arkesel/callback');

    $result = new ArkeselClient()->send($config, 'Hello there', ['0244123456']);

    expect($result->successful)->toBeTrue();

    Http::assertSent(
        static fn($request): bool => $request->url() === 'https://sms.arkesel.com/api/v2/sms/send'
        && !array_key_exists('callback_url', $request->data()),
    );
});

it('fails loudly when an explicit non-public callback url is supplied in production', function (): void {
    Http::fake();
    app()['env'] = 'production';

    $result = new ArkeselClient()->send(
        testArkeselConfig(callbackUrl: 'https://example.com/callback'),
        'Hello',
        ['0244123456'],
        'http://localhost:8000/api/sms/arkesel/callback',
    );

    expect($result->successful)
        ->toBeFalse()
        ->and($result->statusCode)
        ->toBe(422)
        ->and($result->message)
        ->toBe('The SMS callback URL must be a public http or https URL.');

    Http::assertNothingSent();
});

it('sends an explicit public https callback url in production', function (): void {
    Http::fake([
        'https://sms.arkesel.com/api/v2/sms/send' => Http::response([
            'status' => 'success',
            'data' => [['recipient' => '233244123456', 'id' => 'sms_public']],
        ], 200),
    ]);
    app()['env'] = 'production';

    $result = new ArkeselClient()->send(
        testArkeselConfig(),
        'Hello',
        ['0244123456'],
        'https://ticketlab.app/api/sms/arkesel/callback',
    );

    expect($result->successful)->toBeTrue();

    Http::assertSent(
        static fn($request): bool => $request['callback_url'] === 'https://ticketlab.app/api/sms/arkesel/callback',
    );
});

it('fails without retry on Arkesel client errors', function (): void {
    Http::fake([
        'https://sms.arkesel.com/api/v2/sms/send' => Http::response([
            'status' => 'error',
            'message' => 'Bad request',
        ], 422),
    ]);

    $result = new ArkeselClient()->send(testArkeselConfig(), 'Hello', ['233244123456']);

    expect($result->successful)->toBeFalse()->and($result->retryable)->toBeFalse()->and($result->statusCode)->toBe(422);
});

it('marks server errors as retryable', function (): void {
    Http::fake([
        'https://sms.arkesel.com/api/v2/sms/send' => Http::response([
            'status' => 'error',
            'message' => 'Server error',
        ], 500),
    ]);

    $result = new ArkeselClient()->send(testArkeselConfig(), 'Hello', ['233244123456']);

    expect($result->successful)->toBeFalse()->and($result->retryable)->toBeTrue();
});

it('verifies Arkesel credentials against balance-details and distinguishes invalid vs unreachable', function (): void {
    Http::fake([
        'https://sms.arkesel.com/api/v2/clients/balance-details' => Http::sequence()
            ->push(['status' => 'success', 'data' => ['sms_balance' => 250, 'main_balance' => 'GHS 10.00']], 200)
            ->push(['status' => 'error', 'message' => 'Unauthorized'], 401)
            ->push(['status' => 'error'], 503),
    ]);

    $client = new ArkeselClient();

    $ok = $client->verifyCredentials('valid-key');
    $invalid = $client->verifyCredentials('bad-key');
    $unreachable = $client->verifyCredentials('server-down-key');

    expect($ok['valid'])
        ->toBeTrue()
        ->and($ok['status'])
        ->toBe('valid')
        ->and($ok['sms_balance'])
        ->toBe('250')
        ->and($ok['main_balance'])
        ->toBe('GHS 10.00')
        ->and($invalid['valid'])
        ->toBeFalse()
        ->and($invalid['status'])
        ->toBe('invalid')
        ->and($unreachable['valid'])
        ->toBeFalse()
        ->and($unreachable['status'])
        ->toBe('unreachable');
});
