<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Sms\Arkesel\ArkeselClient;
use App\Services\Sms\Arkesel\ArkeselConfig;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * The single write path for an organisation's Arkesel SMS configuration.
 *
 * Lives below Livewire so a locked or zone-scoped admin cannot alter SMS credentials or sender IDs by replaying
 * component actions, and so credential edits automatically invalidate prior verification fingerprints.
 */
final readonly class OrganizationSmsManager
{
    public const string LOCKED_MESSAGE = 'SMS settings for this organization are locked by the platform administrator.';

    public function __construct(
        private ArkeselClient $client,
    ) {}

    /**
     * @param array{
     *     api_key?: ?string,
     *     sender_id?: ?string,
     *     webhook_secret?: ?string,
     *     daily_limit?: ?int,
     *     update_daily_limit?: bool,
     *     clear_webhook_secret?: bool,
     * } $settings
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateConfig(
        Organization $organization,
        User $actor,
        bool $usesPlatform,
        array $settings = [],
    ): void {
        $this->authorizeManage($organization, $actor);

        $apiKey = $settings['api_key'] ?? null;
        $senderId = $settings['sender_id'] ?? null;
        $webhookSecret = $settings['webhook_secret'] ?? null;
        $dailyLimit = $settings['daily_limit'] ?? null;
        $updateDailyLimit = (bool) ($settings['update_daily_limit'] ?? false);
        $clearWebhookSecret = (bool) ($settings['clear_webhook_secret'] ?? false);

        if ($updateDailyLimit && !$actor->isSuperAdmin()) {
            throw new AuthorizationException('Only the platform administrator can change daily SMS limits.');
        }

        if ($updateDailyLimit && $dailyLimit !== null && $dailyLimit < 1) {
            throw ValidationException::withMessages([
                'smsDailyLimit' => 'Daily SMS limit must be at least 1.',
            ]);
        }

        $wasUsesPlatform = $organization->sms_uses_platform;
        $wasApiKey = $wasUsesPlatform ? '' : trim((string) $organization->sms_api_key);
        $wasSenderId = trim((string) $organization->sms_sender_id);
        $wasWebhookSecret = $wasUsesPlatform ? '' : trim((string) $organization->sms_webhook_secret);
        $hadVerifiedKey = is_string($organization->sms_verified_key) && $organization->sms_verified_key !== '';

        $trimmedSenderId = trim((string) $senderId);

        if ($usesPlatform) {
            if ($trimmedSenderId !== '') {
                $senderError = ArkeselConfig::validateSenderId($trimmedSenderId);
                if ($senderError !== null) {
                    throw ValidationException::withMessages(['smsSenderId' => $senderError]);
                }
            }

            $attributes = [
                'sms_uses_platform' => true,
                'sms_sender_id' => $trimmedSenderId !== '' ? $trimmedSenderId : null,
                'sms_api_key' => null,
                'sms_webhook_secret' => null,
                'sms_verified_key' => null,
                'sms_verified_at' => null,
            ];

            $apiKeyChanged = $wasApiKey !== '';
            $webhookSecretChanged = $wasWebhookSecret !== '';
            $verificationInvalidated = $hadVerifiedKey;
        } else {
            $effectiveApiKey = $apiKey !== null && trim($apiKey) !== '' ? trim($apiKey) : $wasApiKey;

            if ($effectiveApiKey === '') {
                throw ValidationException::withMessages([
                    'smsApiKey' => "Enter the organization's Arkesel API key.",
                ]);
            }

            $senderError = ArkeselConfig::validateSenderId($trimmedSenderId);
            if ($senderError !== null) {
                throw ValidationException::withMessages(['smsSenderId' => $senderError]);
            }

            $effectiveWebhookSecret = self::resolveWebhookSecret(
                $webhookSecret,
                $wasWebhookSecret,
                $clearWebhookSecret,
            );

            $fingerprint = $organization->computeSmsKeyFingerprint($effectiveApiKey, $trimmedSenderId);
            $stillVerified =
                !$wasUsesPlatform
                && $fingerprint !== null
                && is_string($organization->sms_verified_key)
                && hash_equals($organization->sms_verified_key, $fingerprint);

            $attributes = [
                'sms_uses_platform' => false,
                'sms_api_key' => $effectiveApiKey,
                'sms_sender_id' => $trimmedSenderId,
                'sms_webhook_secret' => $effectiveWebhookSecret !== '' ? $effectiveWebhookSecret : null,
            ];

            if (!$stillVerified) {
                $attributes['sms_verified_key'] = null;
                $attributes['sms_verified_at'] = null;
            }

            $apiKeyChanged = $wasUsesPlatform || !hash_equals($effectiveApiKey, $wasApiKey);
            $webhookSecretChanged = $wasUsesPlatform
                ? $effectiveWebhookSecret !== ''
                : !hash_equals($effectiveWebhookSecret, $wasWebhookSecret);
            $verificationInvalidated = $hadVerifiedKey && !$stillVerified;
        }

        if ($updateDailyLimit) {
            $attributes['sms_daily_limit'] = $dailyLimit;
        }

        $organization->forceFill($attributes)->save();
        $organization->refresh();

        $details = [
            'uses_platform' => $usesPlatform,
            'sender_id' => $organization->sms_sender_id,
            'api_key_masked' => $organization->maskedSmsApiKey(),
            'api_key_changed' => $apiKeyChanged,
            'sender_id_changed' => $wasSenderId !== (string) $organization->sms_sender_id,
            'webhook_secret_configured' => filled($organization->sms_webhook_secret),
            'webhook_secret_changed' => $webhookSecretChanged,
            'verification_invalidated' => $verificationInvalidated,
            ...($updateDailyLimit ? ['daily_limit' => $dailyLimit] : []),
        ];

        $this->audit($organization, $actor, 'organization.sms_updated', $details);

        if ($actor->isSuperAdmin()) {
            $this->platformAudit(
                $organization,
                $actor,
                'organization.sms_updated',
                $usesPlatform
                    ? 'Switched organization SMS configuration to platform Arkesel account.'
                    : 'Updated organization custom Arkesel SMS configuration.',
                $details,
            );
        }
    }

    /**
     * Live-verify an organisation's Arkesel API key & Sender ID and persist `sms_verified_key` when valid.
     *
     * @return array{
     *     valid: bool,
     *     status: 'valid'|'invalid'|'unreachable'|'malformed',
     *     message: string,
     *     sms_balance: string|null,
     *     main_balance: string|null,
     *     http_status: int|null,
     * }
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function verifyCredentials(
        Organization $organization,
        User $actor,
        #[\SensitiveParameter]
        ?string $candidateApiKey = null,
        ?string $candidateSenderId = null,
        #[\SensitiveParameter]
        ?string $candidateWebhookSecret = null,
    ): array {
        $this->authorizeManage($organization, $actor);

        $trimmedKey = self::resolveSecretCandidate(
            $candidateApiKey,
            $organization->sms_uses_platform ? '' : (string) $organization->sms_api_key,
        );

        if ($trimmedKey === '') {
            throw ValidationException::withMessages([
                'smsApiKey' => "Enter the organization's Arkesel API key before verifying.",
            ]);
        }

        $trimmedSenderId = self::resolveSecretCandidate($candidateSenderId, (string) $organization->sms_sender_id);

        $senderError = ArkeselConfig::validateSenderId($trimmedSenderId);
        if ($senderError !== null) {
            throw ValidationException::withMessages(['smsSenderId' => $senderError]);
        }

        $trimmedWebhook = self::resolveSecretCandidate(
            $candidateWebhookSecret,
            $organization->sms_uses_platform ? '' : (string) $organization->sms_webhook_secret,
        );

        $result = $this->client->verifyCredentials($trimmedKey);

        if (!$result['valid']) {
            // If verifying the already-stored key failed definitively (401/403/etc.), clear any stale verification.
            if (
                $result['status'] === 'invalid'
                && !$organization->sms_uses_platform
                && hash_equals((string) $organization->sms_api_key, $trimmedKey)
            ) {
                $organization->forceFill([
                    'sms_verified_key' => null,
                    'sms_verified_at' => null,
                ])->save();
            }

            return $result;
        }

        $fingerprint = $organization->computeSmsKeyFingerprint($trimmedKey, $trimmedSenderId);

        $organization->forceFill([
            'sms_uses_platform' => false,
            'sms_api_key' => $trimmedKey,
            'sms_sender_id' => $trimmedSenderId,
            'sms_webhook_secret' => $trimmedWebhook !== '' ? $trimmedWebhook : null,
            'sms_verified_key' => $fingerprint,
            'sms_verified_at' => now(),
        ])->save();

        $organization->refresh();

        $details = [
            'sender_id' => $trimmedSenderId,
            'api_key_masked' => $organization->maskedSmsApiKey(),
            'sms_balance' => $result['sms_balance'],
        ];

        $this->audit($organization, $actor, 'organization.sms_verified', $details);

        if ($actor->isSuperAdmin()) {
            $this->platformAudit(
                $organization,
                $actor,
                'organization.sms_verified',
                'Verified custom Arkesel SMS credentials.',
                $details,
            );
        }

        return $result;
    }

    /**
     * @throws AuthorizationException
     */
    public function setLocked(Organization $organization, User $actor, bool $locked): void
    {
        if (!$actor->isSuperAdmin()) {
            throw new AuthorizationException('Only the platform administrator can lock SMS settings.');
        }

        $wasLocked = $organization->isSmsLocked();

        if ($wasLocked === $locked) {
            return;
        }

        $organization->forceFill([
            'sms_locked' => $locked,
            'sms_locked_at' => $locked ? now() : null,
            'sms_locked_by' => $locked ? $actor->id : null,
        ])->save();

        $action = $locked ? 'organization.sms_locked' : 'organization.sms_unlocked';

        $this->audit($organization, $actor, $action, [
            'sms_locked' => $locked,
        ]);

        $this->platformAudit(
            $organization,
            $actor,
            $action,
            $locked ? 'Locked SMS settings for this organization.' : 'Unlocked SMS settings for this organization.',
            ['sms_locked' => $locked],
        );
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeManage(Organization $organization, User $actor): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($organization->isSmsLocked()) {
            throw new AuthorizationException(self::LOCKED_MESSAGE);
        }

        if (!$organization->canManageSmsConfig($actor)) {
            throw new AuthorizationException('You are not allowed to manage SMS settings for this organization.');
        }
    }

    private static function resolveWebhookSecret(
        #[\SensitiveParameter]
        ?string $candidate,
        #[\SensitiveParameter]
        string $existing,
        bool $clear,
    ): string {
        if ($clear) {
            return '';
        }

        return self::resolveSecretCandidate($candidate, $existing);
    }

    private static function resolveSecretCandidate(
        #[\SensitiveParameter]
        ?string $candidate,
        #[\SensitiveParameter]
        string $existing,
    ): string {
        if ($candidate !== null && trim($candidate) !== '') {
            return trim($candidate);
        }

        return trim($existing);
    }

    /**
     * @param array<string, mixed> $details
     */
    private function audit(Organization $organization, User $actor, string $action, array $details): void
    {
        AuditLog::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $actor->id,
            'action' => $action,
            'subject_type' => 'organization',
            'subject_id' => $organization->id,
            'details' => $details,
        ]);
    }

    /**
     * @param array<string, mixed> $details
     */
    private function platformAudit(
        Organization $organization,
        User $actor,
        string $action,
        string $reason,
        array $details,
    ): void {
        PlatformAuditLog::query()->create([
            'user_id' => $actor->id,
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'organization_slug' => $organization->slug,
            'action' => $action,
            'reason' => $reason,
            'details' => $details,
        ]);
    }
}
