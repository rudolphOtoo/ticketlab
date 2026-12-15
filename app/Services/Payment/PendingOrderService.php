<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Reservation;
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
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(function () use ($organizationId, $eventId, $sessionId, $attributes): Order {
                    $fingerprint = $this->payLaterFingerprint($organizationId, $eventId, $sessionId, $attributes);

                    $order = Order::query()
                        ->where('organization_id', $organizationId)
                        ->where('payment_status', OrderStatus::AwaitingPayment->value)
                        ->where('metadata->pay_later_fingerprint', $fingerprint)
                        ->lockForUpdate()
                        ->first();

                    if ($order !== null) {
                        $metadata = is_array($attributes['metadata'] ?? null) ? $attributes['metadata'] : [];
                        $order->forceFill([
                            ...$attributes,
                            'metadata' => [...($order->metadata ?? []), ...$metadata],
                        ])->save();

                        return $order->refresh();
                    }

                    return Order::query()->create(
                        $attributes
                        + [
                            'user_id' => null,
                            'reference' => $this->generateReference(),
                            'payment_method' => PaymentMethod::MobileMoney,
                            'payment_status' => OrderStatus::AwaitingPayment,
                            'paid_at' => null,
                        ],
                    );
                });
            } catch (UniqueConstraintViolationException $exception) {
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

            $order->forceFill($attributes)->save();

            return $order->refresh();
        }

        return Order::query()->create(
            $attributes
            + [
                'user_id' => null,
                'reference' => $this->generateReference(),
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
}
