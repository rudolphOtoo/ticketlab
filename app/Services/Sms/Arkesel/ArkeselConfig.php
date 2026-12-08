<?php

declare(strict_types=1);

namespace App\Services\Sms\Arkesel;

use App\Models\Organization;

final readonly class ArkeselConfig
{
    public bool $isPlatform;

    public bool $isVerified;

    public ?string $configurationError;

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
     *     callback_url: string,
     *     is_platform?: bool,
     *     is_verified?: bool,
     *     configuration_error?: ?string,
     * } $options
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $apiKey,
        public string $senderId,
        #[\SensitiveParameter]
        public string $webhookSecret,
        public array $options,
    ) {
        $this->isPlatform = (bool) ($options['is_platform'] ?? true);
        $this->isVerified = (bool) ($options['is_verified'] ?? false);
        $configurationError = $options['configuration_error'] ?? null;
        $this->configurationError = is_string($configurationError) ? $configurationError : null;
    }

    public static function forOrganization(?Organization $organization = null): self
    {
        $options = self::baseOptions();

        if ($organization !== null && !$organization->sms_uses_platform) {
            return self::forCustomOrganization($organization, $options);
        }

        $senderId = $organization?->effectiveSmsSenderId() ?? '';

        if ($senderId === '') {
            $senderId = trim((string) config('sms.arkesel.sender_id', config('sms.sender_id', 'TicketLab')));
        }

        $apiKey = trim((string) config('sms.arkesel.api_key', ''));
        $callbackUrl = trim((string) config('sms.arkesel.callback_url', ''));

        return new self(
            apiKey: $apiKey,
            senderId: $senderId,
            webhookSecret: trim((string) config('sms.arkesel.webhook_secret', '')),
            options: [
                ...$options,
                'callback_url' => $callbackUrl !== '' ? $callbackUrl : url('/api/sms/arkesel/callback'),
                'is_platform' => true,
                'is_verified' => $apiKey !== '',
                'configuration_error' => null,
            ],
        );
    }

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
     * } $options
     */
    private static function forCustomOrganization(Organization $organization, array $options): self
    {
        $apiKey = trim((string) $organization->sms_api_key);
        $senderId = trim((string) $organization->sms_sender_id);
        $webhookSecret = trim((string) $organization->sms_webhook_secret);
        $configurationError = $apiKey === ''
            ? 'Custom Arkesel SMS is enabled, but this organization has no Arkesel API key configured.'
            : self::validateSenderId($senderId);

        return new self(apiKey: $apiKey, senderId: $senderId, webhookSecret: $webhookSecret, options: [
            ...$options,
            'callback_url' => route('public.sms.arkesel.callback.organization', [
                'organization' => $organization->slug,
            ]),
            'is_platform' => false,
            'is_verified' => $organization->isSmsVerified(),
            'configuration_error' => $configurationError,
        ]);
    }

    /**
     * @return array{
     *     base_url: string,
     *     sandbox: bool,
     *     dry_run: bool,
     *     timeout: int,
     *     rate_per_minute: int,
     *     chunk_size: int,
     *     daily_limit: int,
     *     max_recipients_per_request: int,
     * }
     */
    private static function baseOptions(): array
    {
        return [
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
        ];
    }

    public static function resolve(?Organization $organization = null): self
    {
        return self::forOrganization($organization);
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
        if ($this->configurationError !== null) {
            return false;
        }

        if (!$this->isPlatform) {
            return $this->apiKey !== '' && self::validateSenderId($this->senderId) === null;
        }

        return $this->apiKey !== '' || $this->dryRun();
    }

    public static function validateSenderId(?string $senderId): ?string
    {
        $value = trim((string) $senderId);

        if ($value === '') {
            return 'SMS sender ID is required.';
        }

        if (mb_strlen($value) > 11) {
            return 'SMS sender ID must be 11 characters or fewer.';
        }

        if (preg_match('/^[A-Za-z0-9]+$/', $value) !== 1) {
            return 'SMS sender ID must be alphanumeric (letters and numbers only, max 11 characters).';
        }

        return null;
    }

    /**
     * Arkesel rejects callback URLs that are not reachable from the public internet. Loopback hosts
     * (127.0.0.1, localhost, ::1), private ranges, and reserved local domains such as .test or .local
     * are treated as non-public so callers can omit them instead of failing the send.
     */
    public static function isPublicCallbackUrl(?string $url): bool
    {
        $value = trim((string) $url);

        if ($value === '') {
            return false;
        }

        $parts = parse_url($value);

        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host === '' || $host === 'localhost' || $host === '0.0.0.0' || str_ends_with($host, '.localhost')) {
            return false;
        }

        $ip = trim($host, '[]');

        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        foreach (['.local', '.test', '.invalid', '.example', '.internal'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return false;
            }
        }

        return str_contains($host, '.');
    }
}
