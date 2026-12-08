<?php

declare(strict_types=1);

namespace App\Services\Sms\Drivers;

use App\Services\Sms\Arkesel\ArkeselClient;
use App\Services\Sms\Arkesel\ArkeselConfig;
use App\Services\Sms\Contracts\SmsGatewayInterface;
use App\Support\PhoneNumber;

final class ArkeselSmsGateway implements SmsGatewayInterface
{
    public function __construct(
        private readonly ArkeselClient $client,
        private readonly bool $enabled = true,
    ) {}

    public function send(string $to, string $message, array $context = []): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $config = ArkeselConfig::resolve(null);
        $normalized = PhoneNumber::normalize($to);

        if ($normalized === null || !$config->isConfigured()) {
            return false;
        }

        $result = $this->client->send($config, $message, [$normalized]);

        return $result->successful;
    }

    public function isEnabled(): bool
    {
        $config = ArkeselConfig::resolve(null);

        return $this->enabled && $config->isConfigured();
    }
}
