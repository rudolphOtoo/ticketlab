<?php

declare(strict_types=1);

namespace App\Services\Sms\Arkesel;

use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ArkeselClient
{
    /**
     * @param list<string> $recipients Normalized phone numbers (233...).
     */
    public function send(
        ArkeselConfig $config,
        string $message,
        array $recipients,
        ?string $callbackUrl = null,
    ): ArkeselSendResult {
        if ($config->configurationError !== null) {
            return ArkeselSendResult::failed($config->configurationError, 422);
        }

        $senderError = ArkeselConfig::validateSenderId($config->senderId);
        if ($senderError !== null) {
            return ArkeselSendResult::failed($senderError, 422);
        }

        if (!$config->isPlatform && $config->apiKey === '') {
            return ArkeselSendResult::failed('Organization Arkesel API key is not configured.', 422);
        }

        $normalized = array_values(array_unique(array_filter(
            array_map(static fn(string $recipient): ?string => PhoneNumber::normalize($recipient), $recipients),
            static fn(?string $recipient): bool => $recipient !== null,
        )));

        if ($normalized === []) {
            return ArkeselSendResult::failed('No valid recipients to send to.', 422);
        }

        $callback = trim($callbackUrl ?? $config->callbackUrl());

        if ($callback !== '' && !ArkeselConfig::isPublicCallbackUrl($callback)) {
            // Arkesel rejects loopback URLs. An explicit callback on production is a misconfiguration worth failing
            // loudly; a generated one (or any local/testing environment) is omitted so the SMS still goes out.
            if ($callbackUrl !== null && app()->isProduction()) {
                return ArkeselSendResult::failed('The SMS callback URL must be a public http or https URL.', 422);
            }

            Log::info('Omitting a non-public Arkesel callback URL from the SMS payload.', [
                'callback_url' => $callback,
                'sender' => $config->senderId,
                'dry_run' => $config->dryRun(),
            ]);

            $callback = '';
        }

        if ($config->dryRun()) {
            $ids = [];
            foreach ($normalized as $recipient) {
                $ids[$recipient] = 'dryrun-' . substr(hash('sha256', $recipient . '|' . $message), 0, 24);
            }

            return ArkeselSendResult::ok('Dry run: SMS not sent.', $ids);
        }

        if ($config->apiKey === '') {
            return ArkeselSendResult::failed('Arkesel API key is not configured.', 401);
        }

        $payload = [
            'sender' => $config->senderId,
            'message' => $message,
            'recipients' => $normalized,
        ];

        if ($config->sandbox()) {
            $payload['sandbox'] = true;
        }

        if ($callback !== '') {
            $payload['callback_url'] = $callback;
        }

        try {
            $response = Http::baseUrl($config->baseUrl())
                ->acceptJson()
                ->asJson()
                ->timeout($config->timeout())
                ->withHeaders(['api-key' => $config->apiKey])
                ->post('/sms/send', $payload);
        } catch (Throwable $exception) {
            Log::warning('Arkesel SMS request failed.', [
                'error' => $exception->getMessage(),
                'sender' => $config->senderId,
                'recipient_count' => count($normalized),
            ]);

            return ArkeselSendResult::failed('Could not reach Arkesel.', 0, retryable: true);
        }

        $json = $response->json();
        $status = is_array($json) && is_string($json['status'] ?? null)
            ? (string) $json['status']
            : ($response->successful() ? 'success' : 'error');
        $messageText = is_array($json) && is_string($json['message'] ?? null)
            ? (string) $json['message']
            : $response->body();
        $ids = [];
        $invalid = [];

        $data = is_array($json) ? $json['data'] ?? null : null;
        if (is_array($data)) {
            foreach ($data as $entry) {
                if (!is_array($entry)) {
                    continue;
                }

                $recipient = isset($entry['recipient']) ? PhoneNumber::normalize((string) $entry['recipient']) : null;
                $id = isset($entry['id']) && is_string($entry['id']) ? $entry['id'] : null;
                $invalidNumbers = $entry['invalid numbers'] ?? $entry['invalid_numbers'] ?? null;

                if (is_array($invalidNumbers)) {
                    foreach ($invalidNumbers as $invalidNumber) {
                        $normalizedInvalid = PhoneNumber::normalize((string) $invalidNumber);
                        if ($normalizedInvalid !== null) {
                            $invalid[] = $normalizedInvalid;
                        }
                    }
                }

                if ($recipient !== null && $id !== null && $id !== '') {
                    $ids[$recipient] = $id;
                } elseif ($recipient !== null && $id === null) {
                    $invalid[] = $recipient;
                }
            }
        }

        $retryable = $response->status() >= 500 || $response->status() === 0;
        $invalid = array_values(array_unique($invalid));

        if ($response->status() === 200 && $status === 'success') {
            return ArkeselSendResult::ok($messageText, $ids, $invalid, 'success', 200);
        }

        Log::warning('Arkesel SMS request was not accepted.', [
            'http_status' => $response->status(),
            'status' => $status,
            'message' => $messageText,
            'sender' => $config->senderId,
            'recipient_count' => count($normalized),
        ]);

        return new ArkeselSendResult(false, $response->status(), $status, $messageText, [
            'message_ids' => $ids,
            'invalid_recipients' => $invalid,
            'retryable' => $retryable,
        ]);
    }

    /**
     * Confirm an Arkesel API key against GET /clients/balance-details.
     *
     * @return array{
     *     valid: bool,
     *     status: 'valid'|'invalid'|'unreachable'|'malformed',
     *     message: string,
     *     sms_balance: string|null,
     *     main_balance: string|null,
     *     http_status: int|null,
     * }
     */
    public function verifyCredentials(
        #[\SensitiveParameter]
        ArkeselConfig|string $credentials,
        ?string $baseUrl = null,
        ?int $timeout = null,
    ): array {
        $apiKey = trim($credentials instanceof ArkeselConfig ? $credentials->apiKey : $credentials);
        $resolvedBaseUrl = rtrim(
            $baseUrl
            ?? (
                $credentials instanceof ArkeselConfig
                    ? $credentials->baseUrl()
                    : (string) config('sms.arkesel.base_url', 'https://sms.arkesel.com/api/v2')
            ),
            '/',
        );
        $resolvedTimeout = max(
            2,
            $timeout
            ?? (
                $credentials instanceof ArkeselConfig
                    ? $credentials->timeout()
                    : (int) config('sms.arkesel.timeout', 10)
            ),
        );

        if ($apiKey === '') {
            return $this->verificationResult(false, 'malformed', 'Enter an Arkesel API key.');
        }

        try {
            $response = Http::baseUrl($resolvedBaseUrl)
                ->acceptJson()
                ->connectTimeout(min(5, $resolvedTimeout))
                ->timeout($resolvedTimeout)
                ->withHeaders(['api-key' => $apiKey])
                ->get('/clients/balance-details');
        } catch (Throwable $exception) {
            Log::warning('Arkesel credentials could not be verified: request failed.', [
                'error' => $exception->getMessage(),
            ]);

            return $this->verificationResult(false, 'unreachable', 'Arkesel could not be reached. Try again.');
        }

        $json = $response->json();
        $data = is_array($json) && is_array($json['data'] ?? null) ? $json['data'] : [];
        $status = is_array($json) && is_string($json['status'] ?? null) ? strtolower($json['status']) : '';

        if ($response->successful() && ($status === 'success' || $status === '' || $data !== [])) {
            $smsBalance =
                $data['sms_balance'] ?? $data['balance'] ?? (is_array($json) ? $json['sms_balance'] ?? null : null);
            $mainBalance = $data['main_balance'] ?? null;

            return $this->verificationResult(true, 'valid', 'Arkesel credentials verified.', [
                'sms_balance' => is_scalar($smsBalance) ? (string) $smsBalance : null,
                'main_balance' => is_scalar($mainBalance) ? (string) $mainBalance : null,
                'http_status' => $response->status(),
            ]);
        }

        if ($response->serverError() || $response->status() === 429) {
            return $this->verificationResult(false, 'unreachable', 'Arkesel could not be reached. Try again.', [
                'http_status' => $response->status(),
            ]);
        }

        $providerMessage =
            is_array($json) && is_string($json['message'] ?? null) && trim($json['message']) !== ''
                ? trim($json['message'])
                : 'Arkesel rejected this API key. Check that it belongs to an active account.';

        Log::warning('Arkesel rejected an API key during credential verification.', [
            'http_status' => $response->status(),
        ]);

        return $this->verificationResult(false, 'invalid', $providerMessage, [
            'http_status' => $response->status(),
        ]);
    }

    /**
     * @param 'valid'|'invalid'|'unreachable'|'malformed' $status
     * @param array{sms_balance?: string|null, main_balance?: string|null, http_status?: int|null} $meta
     *
     * @return array{
     *     valid: bool,
     *     status: 'valid'|'invalid'|'unreachable'|'malformed',
     *     message: string,
     *     sms_balance: string|null,
     *     main_balance: string|null,
     *     http_status: int|null,
     * }
     */
    private function verificationResult(bool $valid, string $status, string $message, array $meta = []): array
    {
        return [
            'valid' => $valid,
            'status' => $status,
            'message' => $message,
            'sms_balance' => $meta['sms_balance'] ?? null,
            'main_balance' => $meta['main_balance'] ?? null,
            'http_status' => $meta['http_status'] ?? null,
        ];
    }
}
