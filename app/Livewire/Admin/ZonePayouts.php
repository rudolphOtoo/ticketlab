<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Subdivision;
use App\Models\User;
use App\Services\Payment\OrganizationPaystackManager;
use App\Services\Payment\PaystackConfig;
use App\Services\Payment\PaystackSubaccountResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Connects each zone to its Paystack subaccount and reconciles what every zone has been paid.
 */
#[Layout('layouts.admin')]
#[Title('Zone Payouts')]
class ZonePayouts extends Component
{
    #[Locked]
    public ?int $editingZoneId = null;

    public string $subaccountCode = '';

    /** @var array<int, array{recognised: bool|null, message: string|null, name: string|null, bank: string|null, account: string|null}> */
    #[Locked]
    public array $checks = [];

    public ?string $flashMessage = null;

    public bool $paystackUsesPlatform = true;

    /** Ephemeral: typed only to add or rotate the organisation's key, then cleared. */
    public string $paystackSecretKey = '';

    public string $paystackPublicKey = '';

    public function mount(): void
    {
        $organization = $this->organization();

        $this->paystackUsesPlatform = $organization->paystack_uses_platform;
        $this->paystackPublicKey = (string) $organization->paystack_public_key;
    }

    public function savePaystackGateway(OrganizationPaystackManager $manager): void
    {
        $organization = $this->organization();
        $actor = $this->actor();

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
        $this->flashMessage = $organization->paystack_uses_platform
            ? 'Paystack is now on the platform account. Re-verify every zone before selling paid tickets.'
            : 'The organisation\'s Paystack account was saved. Re-verify every zone before selling paid tickets.';
    }

    public function editZone(int $zoneId): void
    {
        $this->authorizePayoutChange();
        $zone = $this->zone($zoneId);

        if ($zone === null) {
            return;
        }

        $this->resetValidation();
        $this->editingZoneId = $zone->id;
        $this->subaccountCode = $zone->paystack_subaccount_code ?? '';
    }

    public function cancelEdit(): void
    {
        $this->editingZoneId = null;
        $this->subaccountCode = '';
        $this->resetValidation();
    }

    public function saveZone(PaystackSubaccountResolver $subaccounts): void
    {
        $organization = $this->organization();
        $this->authorizePayoutChange();
        $zone = $this->zone($this->editingZoneId);

        if ($zone === null) {
            $this->cancelEdit();

            return;
        }

        $code = trim($this->subaccountCode);

        if ($code === '') {
            $zone->forceFill([
                'paystack_subaccount_code' => null,
                'payout_verified_code' => null,
                'payout_verified_mode' => null,
                'payout_verified_key' => null,
                'payout_verified_at' => null,
                'payout_checked_at' => null,
                'payout_check_error' => null,
            ])->save();
            unset($this->checks[$zone->id]);
            $this->flashMessage = "{$zone->name} is disconnected and can no longer sell paid tickets.";
            $this->cancelEdit();

            return;
        }

        $this->validate(['subaccountCode' => ['regex:/^ACCT_[a-z0-9]+$/i', 'max:64']], [
            'subaccountCode.regex' => 'Paystack subaccount codes look like ACCT_xxxxxxxxxxxx.',
        ]);

        // Never save a code Paystack has not confirmed for the active key; a bad code fails every checkout.
        $check = $this->check($subaccounts, $code, $organization);

        if ($check['recognised'] !== true) {
            $this->addError('subaccountCode', $check['message'] ?? 'Paystack does not recognise this subaccount.');

            return;
        }

        $zone->forceFill(['paystack_subaccount_code' => $code])->save();
        // Stored, so checkout trusts this confirmation without asking Paystack again.
        $subaccounts->markVerified($zone, $organization);
        $this->checks[$zone->id] = $check;
        $this->flashMessage = "{$zone->name} now settles to {$check['name']} ({$check['bank']}).";
        $this->cancelEdit();
    }

    public function verifyZone(int $zoneId, PaystackSubaccountResolver $subaccounts): void
    {
        $organization = $this->organization();
        $this->authorizePayoutChange();
        $zone = $this->zone($zoneId);

        if ($zone?->paystack_subaccount_code !== null) {
            // Re-checks with Paystack now and stores the outcome (an unreachable Paystack keeps the last verdict).
            $result = $subaccounts->verify($zone);
            $this->checks[$zone->id] = [
                ...$this->summary($result['details']),
                'recognised' => $result['recognised'],
                'message' => $subaccounts->rejectionReason($result, $organization),
            ];
        }
    }

    /**
     * @return array{recognised: bool|null, message: string|null, name: string|null, bank: string|null, account: string|null}
     */
    private function check(PaystackSubaccountResolver $subaccounts, string $code, Organization $organization): array
    {
        $result = $subaccounts->inspect($code, $organization);

        return [
            ...$this->summary($result['details']),
            'recognised' => $result['recognised'],
            'message' => $subaccounts->rejectionReason($result, $organization),
        ];
    }

    /**
     * @param array<array-key, mixed> $details
     *
     * @return array{name: string|null, bank: string|null, account: string|null}
     */
    private function summary(array $details): array
    {
        $field = static fn(string $key): ?string => is_scalar($details[$key] ?? null) ? (string) $details[$key] : null;

        return [
            'name' => $field('business_name'),
            'bank' => $field('settlement_bank'),
            'account' => $field('account_number'),
        ];
    }

    private function organizationId(): int
    {
        return (int) $this->actor()->organization_id;
    }

    private function actor(): User
    {
        $user = Auth::user();

        // Redirecting revenue is an owner decision: zone-scoped staff cannot change where payouts go.
        if (
            !$user instanceof User
            || $user->organization_id === null
            || !$user->canManageTeam()
            || $user->subdivision_id !== null
        ) {
            abort(403);
        }

        return $user;
    }

    /**
     * The organisation-wide admin may change payout settings only while the platform has not locked them.
     */
    private function authorizePayoutChange(): void
    {
        $organization = $this->organization();
        $actor = $this->actor();

        if ($organization->canManagePaystackConfig($actor)) {
            return;
        }

        if ($organization->isPaystackLocked() && !$actor->isSuperAdmin()) {
            throw new AuthorizationException(OrganizationPaystackManager::LOCKED_MESSAGE);
        }

        abort(403, 'Only organisation-wide admins can change payout settings.');
    }

    private function zone(?int $zoneId): ?Subdivision
    {
        return $zoneId === null
            ? null
            : Subdivision::query()->where('organization_id', $this->organizationId())->whereKey($zoneId)->first();
    }

    /**
     * @return EloquentCollection<int, Subdivision>
     */
    private function zones(): EloquentCollection
    {
        return Subdivision::query()->where('organization_id', $this->organizationId())->orderBy('name')->get();
    }

    /**
     * Paid revenue per zone: what settled to its subaccount, and what was collected centrally and is still owed.
     *
     * @return Collection<int|string, object{subdivision_id: int|null, orders: int, gross: float, net: float, routed: float, owed: float}>
     */
    private function ledger(int $organizationId): Collection
    {
        /** @var Collection<int|string, object{subdivision_id: int|null, orders: int, gross: float, net: float, routed: float, owed: float}> */
        return Order::query()
            ->where('organization_id', $organizationId)
            ->where('payment_status', OrderStatus::Paid)
            ->groupBy('subdivision_id')
            ->select('subdivision_id')
            ->selectRaw('count(*) as orders')
            ->selectRaw('coalesce(sum(gross_amount), 0) as gross')
            ->selectRaw('coalesce(sum(net_amount), 0) as net')
            ->selectRaw(
                'coalesce(sum(case when payout_subaccount_code is not null then net_amount else 0 end), 0) as routed',
            )
            ->selectRaw('coalesce(sum(case when payout_subaccount_code is null then net_amount else 0 end), 0) as owed')
            ->toBase()
            ->get()
            ->keyBy(static fn(object $row): string => (string) ($row->subdivision_id ?? 'none'));
    }

    public function render(PaystackSubaccountResolver $subaccounts, PaystackConfig $paystack): View
    {
        $organization = $this->organization();
        $organization->loadMissing('paystackLocker');
        $actor = $this->actor();

        return view('livewire.admin.zone-payouts', [
            'organization' => $organization,
            'zones' => $this->zones(),
            'ledger' => $this->ledger($organization->id),
            'mode' => $subaccounts->mode($organization),
            'subaccounts' => $subaccounts,
            'paystack' => $paystack,
            'canManagePaystack' => $organization->canManagePaystackConfig($actor),
        ]);
    }

    private function organization(): Organization
    {
        return Organization::query()->findOrFail($this->organizationId());
    }
}
