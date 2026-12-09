<?php

declare(strict_types=1);

namespace App\Services\Payment;

use DateTimeInterface;

class PaymentGatewayMetadata
{
    /**
     * @param array<string, mixed> $payment
     * @return array<string, mixed>
     */
    public function forPayment(array $payment, ?DateTimeInterface $verifiedAt = null): array
    {
        $amount = $payment['amount'] ?? null;
        $currency = $payment['currency'] ?? null;
        $fees = $payment['fees'] ?? null;
        $split = is_array($payment['fees_split'] ?? null) ? $payment['fees_split'] : [];

        $metadata = [
            'payment_reference' => $payment['reference'] ?? null,
            'gateway_amount_pesewas' => is_numeric($amount) ? (int) $amount : null,
            'gateway_currency' => is_string($currency) ? strtoupper($currency) : null,
            'payment_channel' => $payment['channel'] ?? null,
            'gateway_fee_pesewas' => is_numeric($fees) ? (int) $fees : null,
            'payout_share_pesewas' => is_numeric($split['subaccount'] ?? null) ? (int) $split['subaccount'] : null,
            'platform_share_pesewas' => is_numeric($split['integration'] ?? null) ? (int) $split['integration'] : null,
            'gateway_response' => $payment['gateway_response'] ?? null,
            'gateway_payload' => $payment,
        ];

        if ($verifiedAt !== null) {
            $metadata['payment_verified_at'] = $verifiedAt->format(DATE_ATOM);
            $metadata['fulfilled_at'] = $verifiedAt->format(DATE_ATOM);
        }

        return $metadata;
    }

    /**
     * @param array<string, mixed> $payment
     * @return array<string, mixed>
     */
    public function actualColumns(array $payment): array
    {
        $fees = $payment['fees'] ?? null;
        $split = is_array($payment['fees_split'] ?? null) ? $payment['fees_split'] : [];

        return [
            'actual_paystack_fee_pesewas' => is_numeric($fees) ? (int) $fees : null,
            'actual_paystack_fee_amount' => is_numeric($fees) ? (int) $fees / 100 : null,
            'actual_payout_share_pesewas' => is_numeric($split['subaccount'] ?? null)
                ? (int) $split['subaccount']
                : null,
            'actual_platform_share_pesewas' => is_numeric($split['integration'] ?? null)
                ? (int) $split['integration']
                : null,
        ];
    }
}
