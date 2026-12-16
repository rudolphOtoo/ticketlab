<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\Order;
use App\Models\Organization;
use App\Models\TicketType;
use App\Services\Offers\OfferService;
use App\Services\PaystackFeeCalculator;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes a pay-later order quote from current ticket price, platform fee, and offer validity.
 */
final class OrderPricingService
{
    public function __construct(
        private readonly OfferService $offers,
    ) {}

    /**
     * @return array{changed: bool, gross_amount: float, old_gross_amount: float, offer_id: int|null}
     */
    public function revalidatePayLaterOrder(
        Order $order,
        TicketType $ticketType,
        Organization $organization,
        int $quantity,
    ): array {
        return DB::transaction(function () use ($order, $ticketType, $organization, $quantity): array {
            $lockedTicket = TicketType::query()->whereKey($ticketType->getKey())->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $freshOrganization = Organization::query()->findOrFail($organization->getKey());
            if (!$freshOrganization instanceof Organization) {
                throw new \RuntimeException('Organization could not be loaded.');
            }
            $quantity = max(1, $quantity);
            $baseNet = round((float) $lockedTicket->price * $quantity, precision: 2);

            $offer = $this->validOffer($lockedOrder, $lockedTicket, $freshOrganization, $baseNet);
            $discountedNet = $offer !== null
                ? $this->offers->discountedNet($baseNet, $offer, [(int) $lockedTicket->getKey()])
                : $baseNet;
            $discountAmount = max(0.0, $baseNet - $discountedNet);
            $platformFee = $this->platformFee($freshOrganization);
            $breakdown = PaystackFeeCalculator::breakdown($discountedNet, $platformFee);
            $originalGross = PaystackFeeCalculator::gross($baseNet, $platformFee);

            $oldGross = round((float) $lockedOrder->gross_amount, precision: 2);
            $changed =
                $this->pesewas($lockedOrder->net_amount) !== $this->pesewas($breakdown['net'])
                || $this->pesewas($lockedOrder->fee_amount) !== $this->pesewas($breakdown['processing_fee'])
                || $this->pesewas($lockedOrder->gross_amount) !== $this->pesewas($breakdown['gross'])
                || $this->pesewas($lockedOrder->discount_amount) !== $this->pesewas($discountAmount)
                || $this->pesewas($lockedOrder->original_gross_amount) !== $this->pesewas($originalGross)
                || (int) ($lockedOrder->offer_id ?? 0) !== (int) ($offer->id ?? 0);

            if ($changed) {
                $metadata = is_array($lockedOrder->metadata) ? $lockedOrder->metadata : [];
                $lockedOrder->forceFill([
                    'net_amount' => $breakdown['net'],
                    'fee_amount' => $breakdown['processing_fee'],
                    'gross_amount' => $breakdown['gross'],
                    'discount_amount' => $discountAmount,
                    'original_gross_amount' => $originalGross,
                    'offer_id' => $offer?->id,
                    'metadata' => [
                        ...$metadata,
                        'ticket_type_id' => $lockedTicket->getKey(),
                        'ticket_type_name' => $lockedTicket->name,
                        'quantity' => $quantity,
                        'unit_price' => (float) $lockedTicket->price,
                        'platform_fee' => $breakdown['platform_fee'],
                        'discount_amount' => $discountAmount,
                        'original_gross' => $originalGross,
                    ],
                ])->save();
            }

            return [
                'changed' => $changed,
                'gross_amount' => round($breakdown['gross'], precision: 2),
                'old_gross_amount' => $oldGross,
                'offer_id' => $offer?->id,
            ];
        });
    }

    private function validOffer(
        Order $order,
        TicketType $ticketType,
        Organization $organization,
        float $baseNet,
    ): ?Offer {
        if ($order->offer_id === null) {
            return null;
        }

        $offer = Offer::query()
            ->whereKey($order->offer_id)
            ->where('organization_id', $organization->getKey())
            ->lockForUpdate()
            ->first();

        if ($offer === null || !$offer->isCurrentlyValid()) {
            return null;
        }

        if ($offer->event_id !== null && (int) $offer->event_id !== (int) $ticketType->event_id) {
            return null;
        }

        if ($offer->max_uses_per_user !== null) {
            $used = OfferRedemption::query()
                ->where('offer_id', $offer->id)
                ->where('customer_email', $order->customer_email)
                ->count();

            if ($used >= $offer->max_uses_per_user) {
                return null;
            }
        }

        if ($this->offers->inapplicableReason($offer, $baseNet, [(int) $ticketType->getKey()]) !== null) {
            return null;
        }

        return $offer;
    }

    private function platformFee(Organization $organization): float
    {
        if ($organization->usesOwnPaystack()) {
            return 0.0;
        }

        return max(0.0, (float) ($organization->settings['platform_fee'] ?? 0));
    }

    private function pesewas(float|int|string|null $amount): int
    {
        return PaystackFeeCalculator::toPesewas($amount ?? 0);
    }
}
