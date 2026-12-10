<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\PaymentMethod;
use App\Models\Order;

class PaymentMatcher
{
    /**
     * @param array<string, mixed> $payment
     */
    public function assertMatches(Order $order, array $payment): void
    {
        $reference = $payment['reference'] ?? null;

        if (!is_string($reference) || $reference === '' || !hash_equals($order->gatewayReference(), $reference)) {
            throw new OrderFulfillmentException('The payment reference does not match this order.');
        }

        if (($payment['status'] ?? null) !== 'success') {
            throw new OrderFulfillmentException('The payment has not completed successfully.');
        }

        $amount = $payment['amount'] ?? null;

        if (!is_numeric($amount) || (int) $amount !== $order->gross_pesewas) {
            throw new OrderFulfillmentException('The paid amount does not match the order total.');
        }

        $currency = strtoupper(trim((string) ($payment['currency'] ?? '')));
        $expectedCurrency = strtoupper($order->currency);

        if ($currency === '' || $currency !== $expectedCurrency) {
            throw new OrderFulfillmentException('The payment currency does not match the order currency.');
        }

        $this->assertRouting($order, $payment);
    }

    /**
     * Revenue for a zone must have settled into that zone's subaccount, at exactly the ticket value.
     *
     * @param array<string, mixed> $payment
     */
    private function assertRouting(Order $order, array $payment): void
    {
        $expected = $order->payout_subaccount_code;

        if ($expected === null && !array_key_exists('subaccount', $payment)) {
            return;
        }

        $subaccount = $payment['subaccount'] ?? null;
        $actual = is_array($subaccount) ? $subaccount['subaccount_code'] ?? null : null;

        if ($actual !== $expected) {
            throw new OrderFulfillmentException('The payment settled to a different payout account than this order.');
        }

        $split = is_array($payment['fees_split'] ?? null) ? $payment['fees_split'] : null;

        if ($expected !== null && is_array($split)) {
            $paystack = $split['paystack'] ?? null;
            $integration = $split['integration'] ?? null;
            $subaccount = $split['subaccount'] ?? null;

            // Money must be conserved: paystack fee + main share + zone share == paid amount.
            if (is_numeric($paystack) && is_numeric($integration) && is_numeric($subaccount)) {
                if (((int) $paystack + (int) $integration + (int) $subaccount) !== (int) ($payment['amount'] ?? 0)) {
                    throw new OrderFulfillmentException('The payment split does not conserve money.');
                }
            }

            // In Design B the main account keeps the full transaction charge (platform fee).
            $transactionCharge = $order->metadata['paystack']['transaction_charge_pesewas'] ?? null;
            if (
                is_numeric($integration)
                && is_numeric($transactionCharge)
                && (int) $integration !== (int) $transactionCharge
            ) {
                throw new OrderFulfillmentException('The platform share does not match the transaction charge.');
            }
        }
    }

    public function paymentMethod(mixed $channel, PaymentMethod $fallback): PaymentMethod
    {
        return match ($channel) {
            'mobile_money' => PaymentMethod::MobileMoney,
            'card' => PaymentMethod::Card,
            default => $fallback,
        };
    }
}
