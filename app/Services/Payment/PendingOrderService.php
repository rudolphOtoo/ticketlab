<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\TicketType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates or refreshes the single pending order attached to a checkout reservation,
 * so retrying checkout reuses the same order reference instead of minting duplicates.
 */
class PendingOrderService
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function persist(Reservation $reservation, array $attributes): Order
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(fn(): Order => $this->storeOrder($reservation, $attributes));
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === 2) {
                    throw $exception;
                }
            }
        }

        throw new InvalidArgumentException('Unable to create a checkout order.');
    }

    /**
     * Create or reuse an intentional unpaid registration (no reservation/seat hold).
     *
     * @param array<string, mixed> $attributes
     */
    public function persistAwaitingPayment(
        int $organizationId,
        int $eventId,
        string $sessionId,
        array $attributes,
    ): Order {
        $fingerprint = $this->payLaterFingerprint($organizationId, $eventId, $sessionId, $attributes);
        $metadata = is_array($attributes['metadata'] ?? null) ? $attributes['metadata'] : [];
        $attributes['pay_later_fingerprint'] = $fingerprint;
        $attributes['metadata'] = [...$metadata, 'pay_later_fingerprint' => $fingerprint];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(function () use ($organizationId, $attributes): Order {
                    $order = Order::query()
                        ->where('organization_id', $organizationId)
                        ->whereIn('payment_status', [
                            OrderStatus::AwaitingPayment->value,
                            OrderStatus::Pending->value,
                        ])
                        ->where('pay_later_fingerprint', $attributes['pay_later_fingerprint'])
                        ->lockForUpdate()
                        ->first();

                    if ($order !== null) {
                        if ($order->payment_status === OrderStatus::Pending) {
                            return $order->refresh();
                        }

                        $metadata = $attributes['metadata'];
                        unset($attributes['reservation_id']);
                        $order->forceFill([
                            ...$attributes,
                            'verification_code' => $order->verification_code ?: $this->generateVerificationCode(),
                            'metadata' => [...($order->metadata ?? []), ...$metadata],
                        ])->save();

                        return $order->refresh();
                    }

                    return Order::query()->create(
                        $attributes
                        + [
                            'user_id' => null,
                            'reference' => $this->generateReference(),
                            'verification_code' => $this->generateVerificationCode(),
                            'payment_method' => PaymentMethod::MobileMoney,
                            'payment_status' => OrderStatus::AwaitingPayment,
                            'paid_at' => null,
                        ],
                    );
                });
            } catch (UniqueConstraintViolationException $exception) {
                $existing = Order::query()
                    ->where('pay_later_fingerprint', $fingerprint)
                    ->whereIn('payment_status', [
                        OrderStatus::AwaitingPayment->value,
                        OrderStatus::Pending->value,
                    ])
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }

                if ($attempt === 2) {
                    throw $exception;
                }
            }
        }

        throw new InvalidArgumentException('Unable to create this registration.');
    }

    /**
     * Attach a reservation to an awaiting-payment order and move it into pending checkout.
     *
     * @param array<string, mixed> $attributes
     */
    public function beginPendingPayment(Order $order, Reservation $reservation, array $attributes): Order
    {
        return DB::transaction(function () use ($order, $reservation, $attributes): Order {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (
                $locked->payment_status === OrderStatus::Paid
                || $locked->payment_status === OrderStatus::RequiresReview
            ) {
                throw new InvalidArgumentException('This order has already been paid or is under review.');
            }

            if (
                $locked->payment_status !== OrderStatus::AwaitingPayment
                && $locked->payment_status !== OrderStatus::Pending
            ) {
                throw new InvalidArgumentException('This registration cannot be paid right now.');
            }

            if (
                $locked->payment_status === OrderStatus::Pending
                && $locked->reservation_id !== null
                && (int) $locked->reservation_id !== (int) $reservation->getKey()
            ) {
                throw new InvalidArgumentException('This registration already has an active checkout in progress.');
            }

            $paystack = is_array($locked->metadata['paystack'] ?? null) ? $locked->metadata['paystack'] : null;
            $metadata = is_array($attributes['metadata'] ?? null) ? $attributes['metadata'] : [];
            if ($paystack !== null) {
                $metadata['paystack'] = $paystack;
            }

            $locked->forceFill([
                ...$attributes,
                'reservation_id' => $reservation->getKey(),
                'payment_status' => OrderStatus::Pending,
                'paid_at' => null,
                'metadata' => [...($locked->metadata ?? []), ...$metadata],
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Clear a pending order's stale hold and payment attempt before a fresh attempt starts.
     * Keep only the attempt number so Paystack gets a new gateway reference.
     */
    public function clearStalePendingAttempt(Order $order): Order
    {
        return DB::transaction(static function () use ($order): Order {
            $reservationId = self::reservationId($order);
            $reservation = $reservationId === null
                ? null
                : Reservation::query()->select(['id', 'ticket_type_id'])->find($reservationId);
            $tier = $reservation === null
                ? null
                : TicketType::query()->whereKey($reservation->ticket_type_id)->lockForUpdate()->first();
            $hold = $reservation === null
                ? null
                : Reservation::query()->whereKey($reservation->id)->lockForUpdate()->first();
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->payment_status !== OrderStatus::Pending) {
                throw new InvalidArgumentException('This registration cannot be paid right now.');
            }

            if (
                (string) (self::reservationId($locked) ?? '') !== (string) ($reservationId ?? '')
                || $locked->gatewayReference() !== $order->gatewayReference()
            ) {
                throw new InvalidArgumentException('This registration payment changed. Please try again.');
            }

            if ($hold !== null && $hold->status === ReservationStatus::Active) {
                $hold->update([
                    'status' => $hold->expires_at->isPast() ? ReservationStatus::Expired : ReservationStatus::Released,
                ]);
                $tier?->restock((int) $hold->quantity);
            }

            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $attempt = is_array($metadata['paystack'] ?? null) ? $metadata['paystack']['attempt'] ?? null : null;
            unset(
                $metadata['paystack'],
                $metadata['reservation_id'],
                $metadata['reservation_expires_at'],
                $metadata['payment_started_at'],
            );
            if (is_int($attempt) && $attempt > 0) {
                $metadata['paystack'] = ['attempt' => $attempt];
            }

            $locked->forceFill([
                'payment_status' => OrderStatus::AwaitingPayment,
                'reservation_id' => null,
                'metadata' => $metadata,
            ])->save();

            return $locked->refresh();
        });
    }

    private static function reservationId(Order $order): ?int
    {
        if ($order->reservation_id !== null) {
            return (int) $order->reservation_id;
        }

        $metadataReservation = $order->metadata['reservation_id'] ?? null;

        return is_numeric($metadataReservation) ? (int) $metadataReservation : null;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function payLaterFingerprint(
        int $organizationId,
        int $eventId,
        string $sessionId,
        array $attributes,
    ): string {
        $metadata = is_array($attributes['metadata'] ?? null) ? $attributes['metadata'] : [];

        return hash('sha256', implode('|', [
            (string) $organizationId,
            (string) $eventId,
            $sessionId,
            mb_strtolower(trim((string) ($attributes['customer_email'] ?? ''))),
            (string) ($metadata['ticket_type_id'] ?? ''),
            (string) ($metadata['quantity'] ?? ''),
            (string) ($attributes['subdivision_id'] ?? ''),
        ]));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function storeOrder(Reservation $reservation, array $attributes): Order
    {
        $order = Order::query()->where('reservation_id', $reservation->getKey())->lockForUpdate()->first();

        if ($order !== null) {
            if ($order->payment_status !== OrderStatus::Pending) {
                throw new InvalidArgumentException(
                    'This checkout already has a payment that is under review or completed.',
                );
            }

            // The open Paystack transaction belongs to the order, not to this form submission.
            $paystack = $order->metadata['paystack'] ?? null;

            if ($paystack !== null && is_array($attributes['metadata'] ?? null)) {
                $attributes['metadata']['paystack'] = $paystack;
            }

            $order->forceFill([
                ...$attributes,
                'verification_code' => $order->verification_code ?: $this->generateVerificationCode(),
            ])->save();

            return $order->refresh();
        }

        return Order::query()->create(
            $attributes
            + [
                'user_id' => null,
                'reference' => $this->generateReference(),
                'verification_code' => $this->generateVerificationCode(),
                'payment_method' => PaymentMethod::MobileMoney,
                'payment_status' => OrderStatus::Pending,
                'paid_at' => null,
            ],
        );
    }

    private function generateReference(): string
    {
        do {
            $reference = 'TKT-' . strtoupper((string) Str::ulid());
        } while (Order::query()->where('reference', $reference)->exists());

        return $reference;
    }

    private function generateVerificationCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Order::query()->where('verification_code', $code)->exists());

        return $code;
    }
}
