<?php

declare(strict_types=1);

namespace App\Services\Sms\Arkesel;

use App\Models\Organization;

final readonly class ArkeselConfig
{
    /**
     * @param array{
     *     base_url: string,
     *     sandbox: bool,
     *     dry_run: bool,
     *     timeout: int,
     *     rate_per_minute: int,
     *     chunk_size: int,
     *     daily_limit: int,
     *     max_recipients_per_request: int,
     *     callback_url: string
     * } $options
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $apiKey,
        public string $senderId,
        #[\SensitiveParameter]
        public string $webhookSecret,
        public array $options,
    ) {}

    public static function resolve(?Organization $organization = null): self
    {
        $senderId = $organization?->effectiveSmsSenderId();

        if ($senderId === null || $senderId === '') {
            $senderId = trim((string) config('sms.arkesel.sender_id', ''));
        }

        return new self(
            apiKey: trim((string) config('sms.arkesel.api_key', '')),
            senderId: $senderId,
            webhookSecret: trim((string) config('sms.arkesel.webhook_secret', '')),
            options: [
                'base_url' => rtrim((string) config('sms.arkesel.base_url', 'https://sms.arkesel.com/api/v2'), '/'),
                'sandbox' => (bool) config('sms.arkesel.sandbox', false),
                'dry_run' => (bool) config('sms.arkesel.dry_run', !app()->isProduction()),
                'timeout' => max(2, (int) config('sms.arkesel.timeout', 10)),
                'rate_per_minute' => max(1, (int) config('sms.arkesel.rate_per_minute', 60)),
                'chunk_size' => max(1, min(100, (int) config('sms.arkesel.chunk_size', 100))),
                'daily_limit' => max(0, (int) config('sms.arkesel.daily_limit', 500)),
                'max_recipients_per_request' => max(1, min(
                    10_000,
                    (int) config('sms.arkesel.max_recipients_per_request', 100),
                )),
                'callback_url' => trim((string) config('sms.arkesel.callback_url', '')),
            ],
        );
    }

    public function baseUrl(): string
    {
        return $this->options['base_url'];
    }

    public function sandbox(): bool
    {
        return $this->options['sandbox'];
    }

    public function dryRun(): bool
    {
        return $this->options['dry_run'];
    }

    public function timeout(): int
    {
        return $this->options['timeout'];
    }

    public function ratePerMinute(): int
    {
        return $this->options['rate_per_minute'];
    }

    public function chunkSize(): int
    {
        return $this->options['chunk_size'];
    }

    public function dailyLimit(): int
    {
        return $this->options['daily_limit'];
    }

    public function maxRecipientsPerRequest(): int
    {
        return $this->options['max_recipients_per_request'];
    }

    public function callbackUrl(): string
    {
        return $this->options['callback_url'];
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' || $this->dryRun();
    }

    public static function validateSenderId(?string $senderId): ?string
    {
        $value = trim((string) $senderId);

        if ($value === '') {
            return 'SMS sender ID is required.';
        }

        $isAlphanumeric = (bool) preg_match('/^[A-Za-z0-9]+$/', $value);
        $length = mb_strlen($value);

        if ($isAlphanumeric && $length > 11) {
            return 'Alphanumeric sender IDs must be 11 characters or fewer.';
        }

        if (!$isAlphanumeric && $length > 14) {
            return 'Numeric sender IDs must be 14 characters or fewer.';
        }

        return null;
    }
}
