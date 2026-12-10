<?php

declare(strict_types=1);

namespace App\Livewire\Platform;

use App\Enums\OrganizationStatus;
use App\Livewire\Concerns\UploadsImages;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\Subdivision;
use App\Models\User;
use App\Services\Payment\OrganizationPaystackManager;
use App\Services\Payment\PaystackConfig;
use App\Services\Payment\PaystackSubaccountResolver;
use App\Services\Platform\OrganizationLifecycle;
use App\Services\Sms\OrganizationSmsManager;
use App\Support\MediaUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Super admin edits an organisation's identity and adds zones.
 *
 * The web address (slug) is not editable here: it is printed on tickets and shared links, so changing it is a
 * separate, deliberate decision. Existing zones and their payout accounts are managed by the organisation admin.
 */
#[Layout('layouts.platform')]
#[Title('Edit organisation')]
class EditOrganization extends Component
{
    use UploadsImages;

    #[Locked]
    public int $organizationId;

    public string $name = '';

    public string $subdivisionLabel = 'Zone';

    public string $contactEmail = '';

    public string $contactPhone = '';

    public string $logoUrl = '';

    public string $brandColor = '#18181b';

    public string $timezone = 'Africa/Accra';

    public string $newZoneName = '';

    public string $newZoneSubaccount = '';

    public ?string $flashMessage = null;

    public bool $paystackUsesPlatform = true;

    /** Ephemeral: typed only to add or rotate a key, then cleared from the component. */
    public string $paystackSecretKey = '';

    public string $paystackPublicKey = '';

    public bool $paystackLocked = false;

    /** Super-admin only: flat service fee (GHS per order) kept by the main Paystack account. */
    public string $serviceFee = '0';

    public bool $smsUsesPlatform = true;

    /** Ephemeral: typed only to add or rotate the Arkesel API key, then cleared from the component. */
    public string $smsApiKey = '';

    public string $smsSenderId = '';

    /** Ephemeral: typed only to add or rotate the Arkesel webhook secret, then cleared from the component. */
    public string $smsWebhookSecret = '';

    public bool $smsLocked = false;

    public ?int $smsDailyLimit = null;

    public ?string $smsVerificationStatus = null;

    public ?string $smsVerificationError = null;

    /** Why the organisation is being suspended, archived or reactivated: required, and kept in the audit trail. */
    public string $statusReason = '';

    public string $deleteReason = '';

    /** The organisation's web address, typed to confirm a delete. */
    public string $deleteConfirmation = '';

    public function mount(Organization $organization): void
    {
        self::superAdmin();
        $settings = $organization->settings ?? [];

        $this->organizationId = $organization->id;
        $this->name = $organization->name;
        $this->subdivisionLabel = $organization->subdivision_label;
        $this->contactEmail = is_string($settings['contact_email'] ?? null) ? $settings['contact_email'] : '';
        $this->contactPhone = is_string($settings['contact_phone'] ?? null) ? $settings['contact_phone'] : '';
        // The URL field shows pasted links only; an uploaded logo is shown as a preview with a Remove button.
        $this->logoUrl = MediaUrl::isExternal($organization->logo_url) ? (string) $organization->logo_url : '';
        $this->brandColor = is_string($settings['brand_color'] ?? null) ? $settings['brand_color'] : '#18181b';
        $this->timezone = is_string($settings['timezone'] ?? null) ? $settings['timezone'] : 'Africa/Accra';
        $this->paystackUsesPlatform = $organization->paystack_uses_platform;
        $this->paystackPublicKey = (string) $organization->paystack_public_key;
        $this->paystackLocked = $organization->paystack_locked;
        $this->serviceFee = (string) ($organization->settings['platform_fee'] ?? 0);
        $this->smsUsesPlatform = $organization->sms_uses_platform;
        $this->smsSenderId = $organization->sms_sender_id ?? '';
        $this->smsLocked = $organization->sms_locked;
        $this->smsDailyLimit = $organization->sms_daily_limit !== null ? (int) $organization->sms_daily_limit : null;
    }

    public function save(): void
    {
        $actor = self::superAdmin();

        $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'subdivisionLabel' => ['required', 'string', 'max:30'],
            'contactEmail' => ['required', 'email', 'max:255'],
            'contactPhone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'logoUrl' => ['nullable', 'url:https', 'max:2048'],
            'brandColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'timezone' => ['required', 'timezone:all'],
        ]);

        $organization = $this->organization();
        $before = $organization->only(['name', 'subdivision_label', 'logo_url']);

        $previousLogo = $organization->logo_url;
        $logo = $this->nextLogo($organization, $previousLogo);

        $organization->forceFill([
            'name' => trim($this->name),
            'subdivision_label' => trim($this->subdivisionLabel),
            'logo_url' => $logo,
            'settings' => [
                ...($organization->settings ?? []),
                'contact_email' => $this->contactEmail,
                'contact_phone' => $this->contactPhone !== '' ? $this->contactPhone : null,
                'brand_color' => $this->brandColor,
                'timezone' => $this->timezone,
            ],
        ])->save();

        // A replaced uploaded logo is deleted from Cloudinary; pasted links are never touched.
        if ($previousLogo !== $logo) {
            MediaUrl::deleteStored($previousLogo);
        }

        $this->pendingImageSaved('logo');
        $this->audit($actor, 'organization.updated', ['before' => $before]);
        $this->flashMessage = "{$organization->name} was updated.";
    }

    public function savePaystackGateway(OrganizationPaystackManager $manager): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();

        $this->validate([
            'paystackSecretKey' => ['nullable', 'string', 'max:255'],
            'paystackPublicKey' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $manager->updateGateway(
                $organization,
                $actor,
                $this->paystackUsesPlatform,
                $this->paystackSecretKey,
                $this->paystackPublicKey,
            );
        } catch (ValidationException $exception) {
            $this->paystackSecretKey = '';

            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, (string) ($messages[0] ?? 'These Paystack settings could not be saved.'));
            }

            return;
        }

        $organization->refresh();
        $this->paystackSecretKey = '';
        $this->paystackPublicKey = (string) $organization->paystack_public_key;
        $this->paystackUsesPlatform = $organization->paystack_uses_platform;
        $this->serviceFee = (string) ($organization->settings['platform_fee'] ?? 0);
        $this->flashMessage = $organization->paystack_uses_platform
            ? 'Paystack settings now use the platform account. Re-verify each zone before selling paid tickets.'
            : "{$organization->name}'s Paystack account was saved. Re-verify each zone before selling paid tickets.";
    }

    public function saveServiceFee(): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();

        $this->validate([
            'serviceFee' => ['required', 'numeric', 'min:0', 'max:9999.99'],
        ]);

        // An organisation on its own Paystack account never keeps a platform service fee.
        $value = $organization->usesOwnPaystack() ? 0.0 : (float) $this->serviceFee;

        $before = $organization->settings['platform_fee'] ?? null;

        $organization->forceFill([
            'settings' => [
                ...($organization->settings ?? []),
                'platform_fee' => $value,
            ],
        ])->save();

        $this->serviceFee = (string) $value;
        $this->audit($actor, 'organization.service_fee_updated', [
            'before' => $before,
            'after' => $value,
        ]);
        $this->flashMessage = 'Service fee saved.';
    }

    public function togglePaystackLock(OrganizationPaystackManager $manager): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();

        $manager->setLocked($organization, $actor, !$organization->isPaystackLocked());

        $organization->refresh();
        $this->paystackLocked = $organization->paystack_locked;
        $this->flashMessage = $organization->paystack_locked
            ? 'Paystack settings are locked for this organization.'
            : 'Paystack settings are unlocked for this organisation.';
    }

    public function saveSmsSettings(OrganizationSmsManager $manager): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();
        $this->smsVerificationStatus = null;
        $this->smsVerificationError = null;

        $this->validate([
            'smsApiKey' => ['nullable', 'string', 'max:255'],
            'smsSenderId' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9]*$/'],
            'smsWebhookSecret' => ['nullable', 'string', 'max:255'],
            'smsDailyLimit' => ['nullable', 'integer', 'min:1'],
        ], [
            'smsSenderId.max' => 'SMS sender ID must be 11 characters or fewer.',
            'smsSenderId.regex' => 'SMS sender ID must be alphanumeric (letters and numbers only, max 11 characters).',
        ]);

        try {
            $manager->updateConfig($organization, $actor, $this->smsUsesPlatform, [
                'api_key' => $this->smsApiKey,
                'sender_id' => $this->smsSenderId,
                'webhook_secret' => $this->smsWebhookSecret,
                'daily_limit' => $this->smsDailyLimit,
                'update_daily_limit' => true,
            ]);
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
        $this->smsUsesPlatform = $organization->sms_uses_platform;
        $this->smsSenderId = $organization->sms_sender_id ?? '';
        $this->smsDailyLimit = $organization->sms_daily_limit !== null ? (int) $organization->sms_daily_limit : null;
        $this->flashMessage = $organization->sms_uses_platform
            ? 'SMS settings now use the platform Arkesel account.'
            : "{$organization->name}'s custom Arkesel SMS settings were saved.";
    }

    public function verifySmsCredentials(OrganizationSmsManager $manager): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();
        $this->resetErrorBag(['smsApiKey', 'smsSenderId', 'smsWebhookSecret']);
        $this->smsVerificationStatus = null;
        $this->smsVerificationError = null;

        try {
            $result = $manager->verifyCredentials(
                $organization,
                $actor,
                $this->smsApiKey,
                $this->smsSenderId,
                $this->smsWebhookSecret,
            );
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
        $this->smsUsesPlatform = $organization->sms_uses_platform;
        $this->smsSenderId = $organization->sms_sender_id ?? '';

        if (!$result['valid']) {
            $this->smsVerificationError = $result['message'];
            $this->addError('smsApiKey', $result['message']);

            return;
        }

        $this->smsVerificationStatus = self::formatBalanceStatus($result);
        $this->flashMessage = "Arkesel credentials verified for {$organization->name}.";
    }

    /**
     * @param array{sms_balance: string|null, main_balance: string|null} $result
     */
    private static function formatBalanceStatus(array $result): string
    {
        $parts = array_filter([
            filled($result['sms_balance']) ? "SMS balance: {$result['sms_balance']}" : null,
            filled($result['main_balance']) ? "Main balance: {$result['main_balance']}" : null,
        ]);

        return $parts !== [] ? 'Verified · ' . implode(' · ', $parts) : 'Verified';
    }

    public function toggleSmsLock(OrganizationSmsManager $manager): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();

        $manager->setLocked($organization, $actor, !$organization->isSmsLocked());

        $organization->refresh();
        $this->smsLocked = $organization->isSmsLocked();
        $this->flashMessage = $organization->isSmsLocked()
            ? 'SMS settings are locked for this organization.'
            : 'SMS settings are unlocked for this organization.';
    }

    public function removeLogo(): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();

        MediaUrl::deleteStored($organization->logo_url);
        $organization->forceFill(['logo_url' => null])->save();
        $this->logoUrl = '';
        $this->discardPendingImage('logo');

        $this->audit($actor, 'organization.logo_removed', []);
        $this->flashMessage = 'The logo was removed.';
    }

    protected function imageUploadFolder(string $field): ?string
    {
        self::superAdmin();

        return $field === 'logo' ? MediaUrl::organizationDirectory($this->organizationId, 'logos') : null;
    }

    /**
     * A new upload wins; otherwise a pasted link; otherwise the current uploaded logo stays.
     */
    private function nextLogo(Organization $organization, ?string $current): ?string
    {
        if ($this->pendingImage('logo') !== null) {
            return $this->pendingImage('logo');
        }

        if ($this->logoUrl !== '') {
            return $this->logoUrl;
        }

        return MediaUrl::isExternal($current) ? null : $current;
    }

    /**
     * Adds a zone. A subaccount code, when given, is verified with Paystack first and stored as verified.
     */
    public function addZone(PaystackSubaccountResolver $subaccounts): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();

        $this->validate(
            [
                'newZoneName' => [
                    'required',
                    'string',
                    'max:100',
                    // Zone names are matched ignoring case (e.g. by tenancy:move-event), so "accra" duplicates "Accra".
                    static function (string $attribute, mixed $value, \Closure $fail) use ($organization): void {
                        $taken = Subdivision::query()
                            ->where('organization_id', $organization->id)
                            ->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))])
                            ->exists();

                        if ($taken) {
                            $fail('This organisation already has a zone with that name.');
                        }
                    },
                ],
                'newZoneSubaccount' => ['nullable', 'string', 'max:64', 'regex:/^ACCT_[a-z0-9]+$/i'],
            ],
            ['newZoneSubaccount.regex' => 'Paystack subaccount codes look like ACCT_xxxxxxxxxxxx.'],
        );

        $code = trim($this->newZoneSubaccount);
        $inspection = $code === '' ? null : $subaccounts->inspect($code, $organization);
        $reason = $inspection === null ? null : $subaccounts->rejectionReason($inspection, $organization);

        if ($reason !== null) {
            $this->addError('newZoneSubaccount', $reason);

            return;
        }

        $zone = DB::transaction(function () use ($organization, $code, $subaccounts, $actor): Subdivision {
            $zone = Subdivision::query()->create([
                'organization_id' => $organization->id,
                'name' => trim($this->newZoneName),
                'slug' => $this->uniqueZoneSlug($organization, $this->newZoneName),
                'paystack_subaccount_code' => $code !== '' ? $code : null,
            ]);

            if ($code !== '') {
                $subaccounts->markVerified($zone, $organization);
            }

            $this->audit($actor, 'organization.zone_added', ['zone' => $zone->name, 'has_subaccount' => $code !== '']);

            return $zone;
        });

        $this->reset(['newZoneName', 'newZoneSubaccount']);
        $this->flashMessage =
            "{$zone->name} was added"
            . ($code === '' ? ' (no payout account yet: paid sales stay paused for it).' : '.');
    }

    /**
     * Suspend, archive or reactivate the organisation, with a reason.
     */
    public function changeStatus(string $to, OrganizationLifecycle $lifecycle): void
    {
        $actor = self::superAdmin();
        $status = OrganizationStatus::tryFrom($to) ?? abort(422);

        $this->validate(['statusReason' => ['required', 'string', 'min:5', 'max:1000']], [
            'statusReason.required' => 'Give a reason: it is kept in the audit trail.',
        ]);

        $organization = $this->organization();
        $reason = trim($this->statusReason);

        match ($status) {
            OrganizationStatus::Active => $lifecycle->reactivate($organization, $actor, $reason),
            OrganizationStatus::Suspended => $lifecycle->suspend($organization, $actor, $reason),
            OrganizationStatus::Archived => $lifecycle->archive($organization, $actor, $reason),
            default => null,
        };

        $this->statusReason = '';
        $this->flashMessage = match ($status) {
            OrganizationStatus::Active
                => "{$organization->name} is active again: its pages, sales and sign-ins are back.",
            OrganizationStatus::Suspended => "{$organization->name} is suspended: its pages are unavailable, sales are "
                . 'stopped and its users are signed out. Nothing was deleted.',
            OrganizationStatus::Archived => "{$organization->name} is archived: like suspended, and hidden from the "
                . 'organisation list. Nothing was deleted.',
            default => "{$organization->name} status updated.",
        };
    }

    /**
     * Deletes an organisation that never took an order or a payment, once its web address is typed exactly.
     */
    public function deleteOrganization(OrganizationLifecycle $lifecycle): void
    {
        $actor = self::superAdmin();
        $organization = $this->organization();

        $this->validate([
            'deleteReason' => ['required', 'string', 'min:5', 'max:1000'],
            'deleteConfirmation' => ['required', 'in:' . $organization->slug],
        ], [
            'deleteReason.required' => 'Give a reason: it is kept in the audit trail.',
            'deleteConfirmation.required' => 'Type the web address to confirm.',
            'deleteConfirmation.in' => 'Type the web address exactly as shown to confirm.',
        ]);

        $blocker = $lifecycle->delete($organization, $actor, trim($this->deleteReason));

        if ($blocker !== null) {
            $this->addError('deleteConfirmation', $blocker);

            return;
        }

        session()->flash(
            'platform_status',
            "{$organization->name} was deleted. Its web address /{$organization->slug} stays reserved.",
        );
        $this->redirectRoute('platform.organizations', navigate: true);
    }

    public function render(
        PaystackSubaccountResolver $subaccounts,
        OrganizationLifecycle $lifecycle,
        PaystackConfig $paystack,
    ): View {
        $organization = $this->organization();
        $organization->loadMissing(['paystackLocker', 'smsLocker']);

        return view('livewire.platform.edit-organization', [
            'deleteBlocker' => $lifecycle->deleteBlocker($organization),
            'history' => PlatformAuditLog::query()
                ->where('organization_id', $organization->id)
                ->with('user:id,name')
                ->latest('id')
                ->limit(20)
                ->get(),
            'organization' => $organization,
            'zones' => Subdivision::query()->where('organization_id', $organization->id)->orderBy('name')->get(),
            'subaccounts' => $subaccounts,
            'paystack' => $paystack,
        ]);
    }

    private function organization(): Organization
    {
        return Organization::query()->findOrFail($this->organizationId);
    }

    private function uniqueZoneSlug(Organization $organization, string $name): string
    {
        $base = Str::slug($name) !== '' ? Str::slug($name) : 'zone';
        $slug = $base;

        for (
            $n = 2;
            Subdivision::query()->where('organization_id', $organization->id)->where('slug', $slug)->exists();
            $n++
        ) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /**
     * @param array<string, mixed> $details
     */
    private function audit(User $actor, string $action, array $details): void
    {
        AuditLog::query()->create([
            'organization_id' => $this->organizationId,
            'user_id' => $actor->id,
            'action' => $action,
            'subject_type' => 'organization',
            'subject_id' => $this->organizationId,
            'details' => $details,
        ]);
    }

    private static function superAdmin(): User
    {
        $user = Auth::user();

        if (!$user instanceof User || !$user->isSuperAdmin()) {
            abort(403, 'Platform Super Admin clearance required.');
        }

        return $user;
    }
}
