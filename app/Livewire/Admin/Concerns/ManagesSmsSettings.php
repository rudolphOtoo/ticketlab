<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Concerns;

use App\Models\Organization;
use App\Models\User;
use App\Services\Sms\OrganizationSmsManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Arkesel SMS configuration state and actions for the Broadcast Hub, the sole admin home for provider settings.
 *
 * Kept in one trait so RBAC, lock, masking, and verification logic stay auditable in one place.
 */
trait ManagesSmsSettings
{
    public bool $smsUsesPlatform = true;

    /** Ephemeral: typed only to add or rotate the organisation's Arkesel API key, then cleared. */
    public string $smsApiKey = '';

    public string $smsSenderId = '';

    /** Ephemeral: typed only to add or rotate the organisation's Arkesel webhook secret, then cleared. */
    public string $smsWebhookSecret = '';

    public ?string $smsVerificationStatus = null;

    public ?string $smsVerificationError = null;

    public ?string $smsFlashMessage = null;

    abstract protected function smsSettingsOrganization(): Organization;

    abstract protected function smsSettingsActor(): User;

    protected function initializeSmsSettings(): void
    {
        $organization = $this->smsSettingsOrganization();

        $this->smsUsesPlatform = (bool) $organization->sms_uses_platform;
        $this->smsSenderId = (string) ($organization->sms_sender_id ?? '');
    }

    public function saveSmsSettings(OrganizationSmsManager $manager): void
    {
        $organization = $this->smsSettingsOrganization();
        $actor = $this->smsSettingsActor();
        $this->smsVerificationStatus = null;
        $this->smsVerificationError = null;
        $this->smsFlashMessage = null;

        try {
            $manager->authorizeManage($organization, $actor);
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        }

        try {
            $this->validate([
                'smsApiKey' => ['nullable', 'string', 'max:255'],
                'smsSenderId' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9]*$/'],
                'smsWebhookSecret' => ['nullable', 'string', 'max:255'],
            ], [
                'smsSenderId.max' => 'SMS sender ID must be 11 characters or fewer.',
                'smsSenderId.regex' => 'SMS sender ID must be alphanumeric (letters and numbers only, max 11 characters).',
            ]);

            $manager->updateConfig($organization, $actor, $this->smsUsesPlatform, [
                'api_key' => $this->smsApiKey,
                'sender_id' => $this->smsSenderId,
                'webhook_secret' => $this->smsWebhookSecret,
            ]);
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        } catch (ValidationException $exception) {
            $this->smsApiKey = '';
            $this->smsWebhookSecret = '';

            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, (string) ($messages[0] ?? 'These SMS settings could not be saved.'));
            }

            return;
        }

        $organization->refresh();
        $this->smsApiKey = '';
        $this->smsWebhookSecret = '';
        $this->smsUsesPlatform = (bool) $organization->sms_uses_platform;
        $this->smsSenderId = (string) ($organization->sms_sender_id ?? '');
        $this->smsFlashMessage = $organization->sms_uses_platform
            ? 'SMS is now using the TicketLab platform Arkesel account.'
            : "{$organization->name}'s Arkesel SMS settings were saved.";
    }

    /**
     * Save the entered credentials and immediately verify them against Arkesel in one flow.
     * Platform mode (or a save validation failure) short-circuits before verification.
     */
    public function saveAndVerifySmsSettings(OrganizationSmsManager $manager): void
    {
        $this->saveSmsSettings($manager);

        if ($this->getErrorBag()->isNotEmpty() || $this->smsUsesPlatform) {
            return;
        }

        $this->verifySmsCredentials($manager);
    }

    public function verifySmsCredentials(OrganizationSmsManager $manager): void
    {
        $organization = $this->smsSettingsOrganization();
        $actor = $this->smsSettingsActor();
        $this->resetErrorBag(['smsApiKey', 'smsSenderId', 'smsWebhookSecret']);
        $this->smsVerificationStatus = null;
        $this->smsVerificationError = null;
        $this->smsFlashMessage = null;

        try {
            $manager->authorizeManage($organization, $actor);
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        }

        try {
            $result = $manager->verifyCredentials(
                $organization,
                $actor,
                $this->smsApiKey,
                $this->smsSenderId,
                $this->smsWebhookSecret,
            );
        } catch (AuthorizationException $exception) {
            abort(403, $exception->getMessage());
        } catch (ValidationException $exception) {
            $this->smsApiKey = '';
            $this->smsWebhookSecret = '';

            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, (string) ($messages[0] ?? 'SMS credentials could not be verified.'));
            }

            return;
        }

        $this->smsApiKey = '';
        $this->smsWebhookSecret = '';
        $organization->refresh();
        $this->smsUsesPlatform = (bool) $organization->sms_uses_platform;
        $this->smsSenderId = (string) ($organization->sms_sender_id ?? '');

        if (!$result['valid']) {
            $this->smsVerificationError = $result['message'];
            $this->addError('smsApiKey', $result['message']);

            return;
        }

        $balanceParts = [];
        if ($result['sms_balance'] !== null && $result['sms_balance'] !== '') {
            $balanceParts[] = "SMS balance: {$result['sms_balance']}";
        }
        if ($result['main_balance'] !== null && $result['main_balance'] !== '') {
            $balanceParts[] = "Main balance: {$result['main_balance']}";
        }

        $this->smsVerificationStatus = $balanceParts !== []
            ? 'Verified · ' . implode(' · ', $balanceParts)
            : 'Verified';
        $this->smsFlashMessage = 'Arkesel credentials verified and saved.';
        $this->afterSmsSettingsVerified();
    }

    /**
     * Hook for hosts that own a disclosure state; verification success is a safe moment to fold it away.
     */
    protected function afterSmsSettingsVerified(): void {}
}
