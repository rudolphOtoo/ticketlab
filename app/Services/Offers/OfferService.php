<?php

declare(strict_types=1);

namespace App\Services\Offers;

use App\Models\Event;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\Order;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OfferService
{
    /**
     * Find a valid offer for the given code, organisation and event.
     *
     * @return array{offer: Offer|null, error: string|null}
     */
    public function resolve(
        string $code,
        Organization $organization,
        ?Event $event = null,
        ?string $customerEmail = null,
    ): array {
        $code = strtoupper(trim($code));

        if ($code === '') {
            return ['offer' => null, 'error' => 'Enter an offer code.'];
        }

        $offer = Offer::query()
            ->where('organization_id', $organization->id)
            ->whereRaw('upper(code) = ?', [$code])
            ->first();

        if ($offer === null) {
            return ['offer' => null, 'error' => 'This offer code is not valid.'];
        }

        if (!$offer->isCurrentlyValid()) {
            return ['offer' => null, 'error' => 'This offer is not available right now.'];
        }

        if ($offer->event_id !== null && ($event === null || $offer->event_id !== $event->id)) {
            return ['offer' => null, 'error' => 'This offer does not apply to this event.'];
        }

        if ($customerEmail !== null && $offer->max_uses_per_user !== null) {
            $used = OfferRedemption::query()
                ->where('offer_id', $offer->id)
                ->where('customer_email', $customerEmail)
                ->count();

            if ($used >= $offer->max_uses_per_user) {
                return ['offer' => null, 'error' => 'You have already used this offer.'];
            }
        }

        return ['offer' => $offer, 'error' => null];
    }

    /**
     * Returns a human-readable reason when the offer does not apply to this order, or null when it applies.
     *
     * @param list<int> $ticketTypeIds
     */
    public function inapplicableReason(Offer $offer, float $netAmount, array $ticketTypeIds = []): ?string
    {
        $applicableIds = $offer->applicableTicketTypeIdList();

        if ($applicableIds !== [] && $ticketTypeIds !== []) {
            $applicable = array_intersect($ticketTypeIds, $applicableIds);

            if ($applicable === []) {
                return 'This offer does not apply to the selected ticket.';
            }
        }

        if (
            $offer->min_order_value_pesewas !== null
            && (int) round($netAmount * 100) < $offer->min_order_value_pesewas
        ) {
            return 'Your order does not meet the minimum value for this offer.';
        }

        return null;
    }

    /**
     * Compute the discounted net amount (in currency units) for an order.
     *
     * @param list<int> $ticketTypeIds
     */
    public function discountedNet(float $netAmount, Offer $offer, array $ticketTypeIds = []): float
    {
        if ($this->inapplicableReason($offer, $netAmount, $ticketTypeIds) !== null) {
            return $netAmount;
        }

        if ($offer->type === 'percent') {
            $discount = $netAmount * ((float) $offer->value / 100.0);

            return max(0.0, $netAmount - $discount);
        }

        // fixed: value in currency units
        $discount = (float) $offer->value;

        return max(0.0, $netAmount - $discount);
    }

    /**
     * @param list<int> $ticketTypeIds
     */
    public function discountAmount(float $netAmount, Offer $offer, array $ticketTypeIds = []): float
    {
        return max(0.0, $netAmount - $this->discountedNet($netAmount, $offer, $ticketTypeIds));
    }

    public function redeem(Offer $offer, Order $order, string $customerEmail): void
    {
        DB::transaction(function () use ($offer, $order, $customerEmail): void {
            $locked = Offer::query()->whereKey($offer->id)->lockForUpdate()->first();

            if ($locked === null || !$locked->isCurrentlyValid()) {
                throw new InvalidArgumentException('This offer is no longer available.');
            }

            $already = OfferRedemption::query()
                ->where('offer_id', $locked->id)
                ->where('order_id', $order->id)
                ->exists();

            if ($already) {
                return;
            }

            if ($locked->max_uses_per_user !== null) {
                $used = OfferRedemption::query()
                    ->where('offer_id', $locked->id)
                    ->where('customer_email', $customerEmail)
                    ->count();

                if ($used >= $locked->max_uses_per_user) {
                    throw new InvalidArgumentException('You have already used this offer.');
                }
            }

            OfferRedemption::query()->create([
                'offer_id' => $locked->id,
                'order_id' => $order->id,
                'customer_email' => $customerEmail,
                'redeemed_at' => now(),
            ]);

            $locked->increment('uses_count');
        });
    }
}
