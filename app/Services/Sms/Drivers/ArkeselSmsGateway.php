<?php

declare(strict_types=1);

namespace App\Services\Sms\Drivers;

use App\Models\Organization;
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

        $config = ArkeselConfig::forOrganization($this->resolveOrganization($context));
        $normalized = PhoneNumber::normalize($to);

        if ($normalized === null || !$config->isConfigured()) {
            return false;
        }

        $result = $this->client->send($config, $message, [$normalized]);

        return $result->successful;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function resolveOrganization(array $context): ?Organization
    {
        $organization = $context['organization'] ?? null;
        if ($organization instanceof Organization) {
            return $organization;
        }

        $organizationId = $context['organization_id'] ?? null;
        if (is_numeric($organizationId)) {
            return Organization::query()->find((int) $organizationId);
        }

        return null;
    }
}
