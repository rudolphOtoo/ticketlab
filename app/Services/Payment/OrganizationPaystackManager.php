<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The single write path for an organisation's Paystack gateway settings.
 *
 * Lives below Livewire so a locked organisation admin cannot change keys by replaying a component action, even if
 * the UI hides the controls.
 */
final readonly class OrganizationPaystackManager
{
    public const string LOCKED_MESSAGE = 'Paystack settings for this organization are locked by the platform administrator.';

    public function __construct(
        private PaystackConfig $config,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateGateway(
        Organization $organization,
        User $actor,
        bool $usesPlatform,
        ?string $secretKey = null,
        ?string $publicKey = null,
    ): void {
        $this->authorizeManage($organization, $actor);

        $wasUsesPlatform = $organization->paystack_uses_platform;
        $wasSecret = $wasUsesPlatform ? '' : trim((string) $organization->paystack_secret_key);
        $wasPublic = trim((string) $organization->paystack_public_key);
        $wasMode = $organization->paystack_mode;

        if ($usesPlatform) {
            $attributes = [
                'paystack_uses_platform' => true,
                'paystack_secret_key' => null,
                'paystack_public_key' => null,
                'paystack_mode' => null,
                'paystack_verified_at' => null,
            ];
            $keyChanged = !$wasUsesPlatform;
        } else {
            $effectiveSecret = $secretKey !== null && trim($secretKey) !== '' ? trim($secretKey) : $wasSecret;

            if ($effectiveSecret === '') {
                throw ValidationException::withMessages([
                    'paystackSecretKey' => "Enter the organization's Paystack secret key.",
                ]);
            }

            $effectivePublic = $publicKey !== null && trim($publicKey) !== '' ? trim($publicKey) : $wasPublic;

            $validation = $this->config->validateCredentials($effectiveSecret, $effectivePublic);

            if (!$validation['valid']) {
                throw ValidationException::withMessages([
                    $validation['field'] => $validation['message'],
                ]);
            }

            $attributes = [
                'paystack_uses_platform' => false,
                'paystack_secret_key' => $effectiveSecret,
                'paystack_public_key' => $effectivePublic !== '' ? $effectivePublic : null,
                'paystack_mode' => $validation['mode'],
                'paystack_verified_at' => now(),
            ];

            $keyChanged = $wasUsesPlatform || !hash_equals($effectiveSecret, $wasSecret);
        }

        $organization->forceFill($attributes)->save();

        if ($keyChanged) {
            $this->invalidateZoneVerifications($organization);
        }

        $this->audit($organization, $actor, 'organization.paystack_updated', [
            'uses_platform' => $usesPlatform,
            'mode' => $attributes['paystack_mode'],
            'key_changed' => $keyChanged,
            'public_key_changed' => !$usesPlatform && $wasPublic !== (string) $attributes['paystack_public_key'],
            'verification_invalidated' => $keyChanged,
            'was_mode' => $wasMode,
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function setLocked(Organization $organization, User $actor, bool $locked): void
    {
        if (!$actor->isSuperAdmin()) {
            throw new AuthorizationException('Only the platform administrator can lock Paystack settings.');
        }

        $wasLocked = $organization->isPaystackLocked();

        if ($wasLocked === $locked) {
            return;
        }

        $organization->forceFill([
            'paystack_locked' => $locked,
            'paystack_locked_at' => $locked ? now() : null,
            'paystack_locked_by' => $locked ? $actor->id : null,
        ])->save();

        $this->audit(
            $organization,
            $actor,
            $locked ? 'organization.paystack_locked' : 'organization.paystack_unlocked',
            [],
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

        if ($organization->isPaystackLocked()) {
            throw new AuthorizationException(self::LOCKED_MESSAGE);
        }

        if (!$organization->canManagePaystackConfig($actor)) {
            throw new AuthorizationException('You are not allowed to manage Paystack settings for this organization.');
        }
    }

    /**
     * A key or account switch makes every stored zone confirmation meaningless until it is re-checked.
     */
    private function invalidateZoneVerifications(Organization $organization): void
    {
        DB::transaction(static function () use ($organization): void {
            Subdivision::query()
                ->where('organization_id', $organization->id)
                ->update([
                    'payout_verified_code' => null,
                    'payout_verified_mode' => null,
                    'payout_verified_key' => null,
                    'payout_verified_at' => null,
                    'payout_checked_at' => null,
                    'payout_check_error' => null,
                ]);
        });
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
}
