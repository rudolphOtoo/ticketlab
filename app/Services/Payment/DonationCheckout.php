<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\DonationStatus;
use App\Jobs\SendDonationAppreciationSms;
use App\Models\Donation;
use App\Models\Event;
use App\Models\Organization;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final readonly class DonationCheckout
{
    public function __construct(
        private PaystackGateway $paystack,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function isDonationPayload(array $data): bool
    {
        $metadata = $data['metadata'] ?? null;
        if (is_array($metadata) && ($metadata['type'] ?? null) === 'donation') {
            return true;
        }

        $reference = $data['reference'] ?? null;

        return is_string($reference) && str_starts_with($reference, 'DON-');
    }

    /**
     * @param array<string, mixed> $details
     *
     * @return array{access_code: string, reference: string, donation_reference: string, donation_id: int}
     */
    public function begin(Event $event, array $details): array
    {
        if (!$event->donations_enabled || $event->isCancelled() || $event->isArchived()) {
            throw new PaystackCheckoutException('Donations are not open for this event.');
        }

        $event->loadMissing('organization');
        $organization = $event->organization;

        $phone = PhoneNumber::normalize(isset($details['donor_phone']) ? (string) $details['donor_phone'] : null);
        if ($phone === null || !PhoneNumber::isValidGhanaMobile($phone)) {
            throw new PaystackCheckoutException('Enter a valid Ghanaian mobile number for your appreciation message.');
        }

        $amount = (int) ($details['amount_pesewas'] ?? 0);
        if ($amount < $event->minimumDonationPesewas()) {
            throw new PaystackCheckoutException('This amount is below the minimum donation.');
        }

        $email = trim((string) ($details['donor_email'] ?? ''));
        if ($email === '') {
            throw new PaystackCheckoutException('An email address is required by Paystack.');
        }

        $name = trim((string) ($details['donor_name'] ?? ''));
        $isAnonymous = (bool) ($details['is_anonymous'] ?? false);
        $note = trim((string) ($details['note'] ?? ''));
        $neutralSubaccount = $this->neutralSubaccount($event);

        $reference = $this->newReference();
        $donation = Donation::query()->create([
            'event_id' => $event->id,
            'organization_id' => $event->organization_id,
            'reference' => $reference,
            'donor_name' => $isAnonymous || $name === '' ? null : $name,
            'donor_email' => $email,
            'donor_phone' => $phone,
            'is_anonymous' => $isAnonymous,
            'note' => $note !== '' ? $note : null,
            'amount' => $amount,
            'currency' => 'GHS',
            'status' => DonationStatus::Pending,
            'paystack_subaccount_code' => $neutralSubaccount,
            'metadata' => [
                'type' => 'donation',
                'event_id' => $event->id,
                'event_title' => $event->title,
                'organization_id' => $event->organization_id,
            ],
        ]);

        $terms = [
            'reference' => $reference,
            'email' => $email,
            'amount' => $amount,
            'currency' => 'GHS',
            'metadata' => [
                'type' => 'donation',
                'donation_id' => $donation->id,
                'event_id' => $event->id,
                'organization_id' => $event->organization_id,
            ],
        ];

        if ($neutralSubaccount !== null) {
            $terms['subaccount'] = $neutralSubaccount;
        }

        try {
            $session = $this->paystack->initialize($terms, $organization);
        } catch (Throwable $exception) {
            $donation->forceFill(['status' => DonationStatus::Failed])->save();

            throw $exception;
        }

        $donation->forceFill([
            'paystack_reference' => $session['reference'],
            'metadata' => [
                ...(is_array($donation->metadata) ? $donation->metadata : []),
                'paystack' => [
                    'access_code' => $session['access_code'],
                    'reference' => $session['reference'],
                    'subaccount' => $neutralSubaccount,
                    'initialized_at' => now()->toIso8601String(),
                ],
            ],
        ])->save();

        return [
            'access_code' => $session['access_code'],
            'reference' => $session['reference'],
            'donation_reference' => $donation->reference,
            'donation_id' => $donation->id,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function handleChargeSuccess(array $data, ?Organization $organization = null): ?Donation
    {
        if (!$this->paystack->isSuccessful($data)) {
            return null;
        }

        $reference = $data['reference'] ?? null;

        if (!is_string($reference) || $reference === '') {
            return null;
        }

        return $this->settle($reference, $organization);
    }

    /**
     * Authoritative verification and idempotent settlement of a donation, from either the webhook or browser callback.
     */
    public function settle(string $reference, ?Organization $organization = null): ?Donation
    {
        $donation = Donation::query()
            ->with('event')
            ->where(
                static fn($query) => $query->where('reference', $reference)->orWhere('paystack_reference', $reference),
            )
            ->first();

        if ($donation === null) {
            return null;
        }

        if ($organization !== null && $donation->organization_id !== $organization->id) {
            Log::critical('A scoped Paystack webhook referenced another organisation\'s donation; ignored.', [
                'webhook_organization_id' => $organization->id,
                'donation_organization_id' => $donation->organization_id,
                'donation_reference' => $donation->reference,
            ]);

            return null;
        }

        if ($donation->status === DonationStatus::Paid) {
            return $donation;
        }

        $gatewayOrganization = $organization ?? Organization::query()->find($donation->organization_id);
        $verification = $this->paystack->verify($reference, $gatewayOrganization);

        if (!$this->paystack->isSuccessful($verification)) {
            Log::warning('Donation verification did not report success.', [
                'donation_reference' => $donation->reference,
                'paystack_reference' => $reference,
            ]);

            return null;
        }

        $gatewayAmount = $verification['amount'] ?? null;
        $gatewayCurrency = $verification['currency'] ?? null;
        if (
            !is_numeric($gatewayAmount)
            || (int) $gatewayAmount !== $donation->amount
            || !is_string($gatewayCurrency)
            || strtoupper($gatewayCurrency) !== strtoupper($donation->currency)
        ) {
            Log::warning('Donation verification amount or currency does not match; not marking paid.', [
                'donation_reference' => $donation->reference,
                'expected_amount' => $donation->amount,
                'expected_currency' => $donation->currency,
                'gateway_amount' => $gatewayAmount,
                'gateway_currency' => $gatewayCurrency,
            ]);

            return null;
        }

        $settledSubaccount = is_array($verification['subaccount'] ?? null)
            ? $verification['subaccount']['subaccount_code'] ?? null
            : null;
        if (
            $donation->paystack_subaccount_code !== null
            && is_string($settledSubaccount)
            && $settledSubaccount !== $donation->paystack_subaccount_code
        ) {
            Log::critical('Donation settled to a different payout account than the neutral account snapshotted at checkout.', [
                'donation_reference' => $donation->reference,
                'expected_subaccount' => $donation->paystack_subaccount_code,
                'settled_subaccount' => $settledSubaccount,
            ]);

            return null;
        }

        $platformFee = 0;
        $feesSplit = is_array($verification['fees_split'] ?? null) ? $verification['fees_split'] : null;
        if (is_array($feesSplit) && is_numeric($feesSplit['integration'] ?? null)) {
            $platformFee = max(0, (int) $feesSplit['integration']);
        }

        $queued = false;
        DB::transaction(static function () use (&$queued, $donation, $verification, $platformFee): void {
            $locked = Donation::query()->whereKey($donation->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== DonationStatus::Pending) {
                return;
            }

            $claimSms = (bool) config('sms.enabled', false) && $locked->sms_queued_at === null;

            $locked->forceFill([
                'status' => DonationStatus::Paid,
                'paid_at' => now(),
                'platform_fee' => $platformFee,
                'sms_queued_at' => $claimSms ? now() : $locked->sms_queued_at,
                'metadata' => [
                    ...(is_array($locked->metadata) ? $locked->metadata : []),
                    'gateway_payload' => $verification,
                    'payment_verified_at' => now()->toIso8601String(),
                ],
            ])->save();

            $queued = $claimSms;
        });

        if ($queued) {
            try {
                SendDonationAppreciationSms::dispatch($donation->id)->onQueue('transactional');
            } catch (Throwable $exception) {
                Log::warning('Donation appreciation SMS could not be queued.', [
                    'donation_id' => $donation->id,
                    'donation_reference' => $donation->reference,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $donation->fresh();
    }

    private function neutralSubaccount(Event $event): ?string
    {
        $code = trim($event->donation_paystack_subaccount_code ?? '');

        return $code !== '' ? $code : null;
    }

    private function newReference(): string
    {
        do {
            $reference = 'DON-' . strtoupper(Str::random(8));
        } while (Donation::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
