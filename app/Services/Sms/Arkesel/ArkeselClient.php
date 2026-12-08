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
        $senderError = ArkeselConfig::validateSenderId($config->senderId);
        if ($senderError !== null) {
            return ArkeselSendResult::failed($senderError, 422);
        }

        $normalized = array_values(array_unique(array_filter(
            array_map(static fn(string $recipient): ?string => PhoneNumber::normalize($recipient), $recipients),
            static fn(?string $recipient): bool => $recipient !== null,
        )));

        if ($normalized === []) {
            return ArkeselSendResult::failed('No valid recipients to send to.', 422);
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

        $callback = $callbackUrl ?? $config->callbackUrl();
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
}
