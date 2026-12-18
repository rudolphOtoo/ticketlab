<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Jobs\SendTicketSms;
use App\Models\Offer;
use App\Models\OfferRedemption;
use App\Models\Order;
use App\Models\TicketType;
use App\Services\Mail\TicketEmailer;
use App\Services\Offers\OfferService;
use App\Services\Reservation\ReservationFulfilmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class OrderFulfillmentService
{
    public function __construct(
        private readonly PaymentMatcher $matcher,
        private readonly ReservationFulfilmentService $reservations,
        private readonly AttendeeIssuer $attendeeIssuer,
        private readonly PaymentReviewService $paymentReview,
        private readonly PaymentGatewayMetadata $gatewayMetadata,
    ) {}

    /**
     * Mark a pending order as paid and issue one QR attendee pass per ticket.
     *
     * @param array<string, mixed> $payment
     */
    public function fulfillReference(string $reference, array $payment = []): ?Order
    {
        $order = Order::findByGatewayReference($reference);

        if ($order === null) {
            Log::warning('A successful payment arrived for an unknown order reference.', [
                'payment_reference' => $reference,
                'payment_amount' => $payment['amount'] ?? null,
            ]);

            return null;
        }

        return $this->fulfill($order, $payment);
    }

    /**
     * @param array<string, mixed> $payment
     */
    public function fulfill(Order $order, array $payment = []): Order
    {
        $passesIssued = false;

        try {
            $fulfilled = DB::transaction(function () use ($order, $payment, &$passesIssued): Order {
                $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

                if (in_array($order->payment_status, [OrderStatus::Paid, OrderStatus::RequiresReview], true)) {
                    $this->flagSecondPayment($order, $payment);

                    return $order->load('attendees');
                }

                if ($order->payment_status !== OrderStatus::Pending) {
                    throw new OrderFulfillmentException('The order is not in a fulfillable state.');
                }

                $this->matcher->assertMatches($order, $payment);

                $metadata = $order->metadata ?? [];
                $this->redeemOffer($order, $metadata);
                $fulfilled = $this->reservations->fulfill($order);
                $paidAt = now();

                $order->forceFill([
                    'reservation_id' => $fulfilled['reservation']->getKey(),
                    'payment_status' => OrderStatus::Paid,
                    'payment_method' => $this->matcher->paymentMethod(
                        $payment['channel'] ?? null,
                        $order->payment_method,
                    ),
                    'currency' => strtoupper((string) $payment['currency']),
                    'paid_at' => $paidAt,
                    'metadata' => array_merge($metadata, $this->gatewayMetadata->forPayment($payment, $paidAt)),
                ])->save();

                if (!$order->attendees()->exists()) {
                    $this->attendeeIssuer->issue($order, $fulfilled['ticket_type'], $fulfilled['quantity'], $metadata);
                    $passesIssued = true;
                }

                return $order->refresh()->load('attendees');
            });
        } catch (Throwable $exception) {
            $this->paymentReview->mark($order, $exception->getMessage(), $payment);

            Log::critical('Payment fulfilment was blocked and requires manual review.', [
                'order_id' => $order->getKey(),
                'order_reference' => $order->reference,
                'reason' => $exception->getMessage(),
                'payment_reference' => $payment['reference'] ?? null,
                'payment_amount' => $payment['amount'] ?? null,
                'payment_currency' => $payment['currency'] ?? null,
            ]);

            throw $exception;
        }

        // Notifications happen after commit and outside the review guard: an outage must never flag a paid order.
        if ($passesIssued) {
            try {
                // Right after the response, not on the next cron run; the cron only retries what is left.
                app(TicketEmailer::class)->sendSoon($fulfilled);
            } catch (Throwable $exception) {
                Log::warning('Ticket email dispatch failed after fulfillment.', [
                    'order_id' => $fulfilled->getKey(),
                    'order_reference' => $fulfilled->reference,
                    'error' => $exception->getMessage(),
                ]);
            }

            try {
                if ((bool) config('sms.enabled', false) && filled($fulfilled->customer_phone)) {
                    SendTicketSms::dispatch($fulfilled->id)->onQueue('transactional');
                }
            } catch (Throwable $exception) {
                Log::warning('Paid ticket SMS dispatch failed after fulfillment.', [
                    'order_id' => $fulfilled->getKey(),
                    'order_reference' => $fulfilled->reference,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $fulfilled;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function redeemOffer(Order $order, array $metadata): void
    {
        if ($order->offer_id === null) {
            return;
        }

        $offer = Offer::query()->whereKey($order->offer_id)->lockForUpdate()->first();

        if ($offer === null) {
            throw new OrderFulfillmentException('The offer attached to this order no longer exists.');
        }

        $already = OfferRedemption::query()->where('offer_id', $offer->id)->where('order_id', $order->id)->exists();

        if ($already) {
            return;
        }

        if ((int) $offer->organization_id !== (int) $order->organization_id || !$offer->isCurrentlyValid()) {
            throw new OrderFulfillmentException('The offer attached to this order is no longer valid.');
        }

        $ticketTypeId = is_numeric($metadata['ticket_type_id'] ?? null) ? (int) $metadata['ticket_type_id'] : null;

        if ($ticketTypeId !== null) {
            $ticketType = TicketType::query()->find($ticketTypeId);

            if (
                $ticketType === null
                || $offer->event_id !== null && (int) $offer->event_id !== (int) $ticketType->event_id
            ) {
                throw new OrderFulfillmentException(
                    'The offer attached to this order no longer applies to this ticket.',
                );
            }
        }

        if ($offer->max_uses_per_user !== null) {
            $used = OfferRedemption::query()
                ->where('offer_id', $offer->id)
                ->where('customer_email', $order->customer_email)
                ->count();

            if ($used >= $offer->max_uses_per_user) {
                throw new OrderFulfillmentException('The offer attached to this order reached its per-customer limit.');
            }
        }

        $quantity = max(1, is_numeric($metadata['quantity'] ?? null) ? (int) $metadata['quantity'] : 1);
        $unitPrice = is_numeric($metadata['unit_price'] ?? null) ? (float) $metadata['unit_price'] : null;
        $baseNet = $unitPrice !== null
            ? round($unitPrice * $quantity, precision: 2)
            : round((float) $order->net_amount + (float) $order->discount_amount, precision: 2);
        $offers = app(OfferService::class);
        $reason = $offers->inapplicableReason($offer, $baseNet, $ticketTypeId !== null ? [$ticketTypeId] : []);

        if ($reason !== null) {
            throw new OrderFulfillmentException($reason);
        }

        try {
            $offers->redeem($offer, $order, $order->customer_email);
        } catch (InvalidArgumentException $exception) {
            throw new OrderFulfillmentException($exception->getMessage());
        }
    }

    /**
     * Webhook retries repeat the settled reference; a different successful reference means the buyer paid twice.
     *
     * @param array<string, mixed> $payment
     */
    private function flagSecondPayment(Order $order, array $payment): void
    {
        $settled = $order->metadata['payment_reference'] ?? null;
        $incoming = $payment['reference'] ?? null;

        if (
            is_string($settled)
            && is_string($incoming)
            && $incoming !== $settled
            && ($payment['status'] ?? null) === 'success'
        ) {
            Log::critical('A second successful payment arrived for a settled order and must be refunded.', [
                'order_id' => $order->getKey(),
                'order_reference' => $order->reference,
                'settled_reference' => $settled,
                'duplicate_reference' => $incoming,
                'payment_amount' => $payment['amount'] ?? null,
            ]);
        }
    }
}
