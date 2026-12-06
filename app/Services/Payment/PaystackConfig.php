<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resolves the Paystack credentials for a request: an organisation's own keys when it has opted in and stored a
 * secret, otherwise the platform's single set from config.
 *
 * The mode is always derived from the secret key prefix. We never trust a stored label over the key itself.
 */
final readonly class PaystackConfig
{
    public const string MODE_TEST = 'test';

    public const string MODE_LIVE = 'live';

    public function secretKey(?Organization $organization = null): string
    {
        if ($organization !== null && $organization->usesOwnPaystack()) {
            return trim((string) $organization->paystack_secret_key);
        }

        return trim((string) config('services.paystack.secret_key', ''));
    }

    public function publicKey(?Organization $organization = null): string
    {
        if ($organization !== null && $organization->usesOwnPaystack()) {
            return trim((string) $organization->paystack_public_key);
        }

        return trim((string) config('services.paystack.public_key', ''));
    }

    public function resolvesToPlatform(?Organization $organization = null): bool
    {
        return $organization === null || !$organization->usesOwnPaystack();
    }

    public function mode(?Organization $organization = null): string
    {
        return self::modeForKey($this->secretKey($organization));
    }

    /**
     * The mode this organisation is expected to be operating in: its stored mode when it has its own keys, else the
     * platform's configured mode, else the mode inferred from the key.
     */
    public function expectedMode(?Organization $organization = null): string
    {
        if ($organization !== null && $organization->usesOwnPaystack()) {
            $stored = $organization->paystack_mode;

            if ($stored === self::MODE_TEST || $stored === self::MODE_LIVE) {
                return $stored;
            }
        }

        $configured = config('services.paystack.mode');
        $configured = is_string($configured) ? strtolower(trim($configured)) : '';

        if ($configured === self::MODE_TEST || $configured === self::MODE_LIVE) {
            return $configured;
        }

        return $this->mode($organization);
    }

    /**
     * A stable, non-reversible identifier of the resolved key. Stored with each zone verification so a key rotation
     * or a switch to another account invalidates old confirmations without ever storing the key.
     */
    public function keyFingerprint(?Organization $organization = null): ?string
    {
        $secretKey = $this->secretKey($organization);

        return $secretKey === '' ? null : hash('sha256', $secretKey);
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.paystack.base_url', 'https://api.paystack.co'), '/');
    }

    /**
     * Confirm a candidate key pair with Paystack before it is persisted.
     *
     * @return array{
     *     valid: bool,
     *     status: 'valid'|'invalid'|'unreachable'|'malformed'|'mismatch',
     *     mode: 'test'|'live'|'unknown',
     *     message: string,
     *     field: 'paystackSecretKey'|'paystackPublicKey',
     *     http_status: int|null,
     * }
     */
    public function validateCredentials(string $secretKey, ?string $publicKey = null): array
    {
        $secretKey = trim($secretKey);
        $mode = self::modeForKey($secretKey);

        if ($mode === 'unknown') {
            return $this->result(false, 'malformed', $mode, 'The secret key must start with sk_test_ or sk_live_.');
        }

        $publicKey = $publicKey === null ? '' : trim($publicKey);

        if ($publicKey !== '') {
            $publicMode = match (true) {
                str_starts_with($publicKey, 'pk_test_') => self::MODE_TEST,
                str_starts_with($publicKey, 'pk_live_') => self::MODE_LIVE,
                default => 'unknown',
            };

            if ($publicMode === 'unknown') {
                return $this->result(
                    false,
                    'malformed',
                    $mode,
                    'The public key must start with pk_test_ or pk_live_.',
                    ['field' => 'paystackPublicKey'],
                );
            }

            if ($publicMode !== $mode) {
                return $this->result(false, 'mismatch', $mode, 'The public key mode does not match the secret key.', [
                    'field' => 'paystackPublicKey',
                ]);
            }
        }

        try {
            $response = Http::withToken($secretKey)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->get($this->baseUrl() . '/subaccount', ['perPage' => 1]);
        } catch (Throwable $exception) {
            Log::warning('Paystack credentials could not be validated: request failed.', [
                'paystack_mode' => $mode,
                'error' => $exception->getMessage(),
            ]);

            return $this->result(false, 'unreachable', $mode, 'Paystack could not be reached. Try again.');
        }

        if ($response->successful() && $response->json('status') === true) {
            return $this->result(true, 'valid', $mode, 'Paystack accepted these keys.');
        }

        // A server error or rate limit says nothing about the key itself: never persist on an inconclusive answer.
        if ($response->serverError() || $response->status() === 429) {
            return $this->result(false, 'unreachable', $mode, 'Paystack could not be reached. Try again.', [
                'http_status' => $response->status(),
            ]);
        }

        Log::warning('Paystack rejected a secret key.', [
            'paystack_mode' => $mode,
            'http_status' => $response->status(),
        ]);

        return $this->result(
            false,
            'invalid',
            $mode,
            'Paystack rejected this secret key. Check that it belongs to the right account and mode.',
            ['http_status' => $response->status()],
        );
    }

    /**
     * @return 'test'|'live'|'unknown'
     */
    public static function modeForKey(string $secretKey): string
    {
        return match (true) {
            str_starts_with(trim($secretKey), 'sk_test_') => self::MODE_TEST,
            str_starts_with(trim($secretKey), 'sk_live_') => self::MODE_LIVE,
            default => 'unknown',
        };
    }

    /**
     * @return array{
     *     valid: bool,
     *     status: 'valid'|'invalid'|'unreachable'|'malformed'|'mismatch',
     *     mode: 'test'|'live'|'unknown',
     *     message: string,
     *     field: 'paystackSecretKey'|'paystackPublicKey',
     *     http_status: int|null,
     * }
     *
     * @param 'valid'|'invalid'|'unreachable'|'malformed'|'mismatch' $status
     * @param 'test'|'live'|'unknown' $mode
     * @param array{field?: 'paystackSecretKey'|'paystackPublicKey', http_status?: int|null} $overrides
     */
    private function result(bool $valid, string $status, string $mode, string $message, array $overrides = []): array
    {
        return [
            'valid' => $valid,
            'status' => $status,
            'mode' => $mode,
            'message' => $message,
            'field' => $overrides['field'] ?? 'paystackSecretKey',
            'http_status' => $overrides['http_status'] ?? null,
        ];
    }
}
