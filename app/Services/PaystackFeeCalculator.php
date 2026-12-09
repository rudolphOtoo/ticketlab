<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PlatformSetting;

/**
 * Paystack Ghana surcharge math engine.
 *
 * Exact pesewa integer arithmetic. Buyers absorb the processor fee so the organization receives 100% of the ticket net value:
 * Gross = (Net + PlatformFee) / (1 - 0.0195).
 */
class PaystackFeeCalculator
{
    public const RATE = 0.0195;

    /** Public so the event page can run the same integer formula in the browser (resources/js/checkout/fees.js). */
    public const int DENOMINATOR_BASIS = 9805;

    public const int SCALE = 10_000;

    /**
     * Configurable fee rate (default 0.0195). Superadmin overrides via PAYSTACK_FEE_PERCENTAGE.
     */
    public static function rate(): float
    {
        $configured = null;

        // Superadmin can change this live via the platform dashboard (stored as a fraction).
        try {
            $raw = PlatformSetting::get('paystack_fee_percentage', null);
            if (is_numeric($raw) && $raw !== '' && $raw !== null) {
                $configured = (float) $raw;
            }
        } catch (\Throwable $e) {
            $configured = null;
        }

        if ($configured === null) {
            try {
                $configured = config('payments.paystack.fee_percentage');
            } catch (\Throwable $e) {
                $configured = null;
            }
        }

        if ($configured === null) {
            $configured = env('PAYSTACK_FEE_PERCENTAGE', self::RATE);
        }

        $configured = (float) $configured;

        // Guard against a rate that would make the denominator zero or negative.
        if ($configured <= 0 || $configured >= 1) {
            return self::RATE;
        }

        return $configured;
    }

    public static function denominatorBasis(): int
    {
        $basis = (int) round((1 - self::rate()) * self::SCALE);

        return $basis > 0 ? $basis : 1;
    }

    public static function grossPesewas(float|int|string $netAmount, float|int|string $platformFee = 0): int
    {
        $netPesewas = self::toPesewas($netAmount);
        $platformFeePesewas = self::toPesewas($platformFee);
        $chargeablePesewas = $netPesewas + $platformFeePesewas;

        if ($chargeablePesewas <= 0) {
            return 0;
        }

        // Integer arithmetic keeps the ceiling exact to the pesewa and avoids
        // binary floating point drift on values such as 0.9805.
        $basis = self::denominatorBasis();

        return intdiv(($chargeablePesewas * self::SCALE) + ($basis - 1), $basis);
    }

    public static function gross(float|int|string $netAmount, float|int|string $platformFee = 0): float
    {
        return (float) (self::grossPesewas($netAmount, $platformFee) / 100);
    }

    /**
     * @return array{
     *     net: float,
     *     platform_fee: float,
     *     processing_fee: float,
     *     gross: float,
     *     net_pesewas: int,
     *     platform_fee_pesewas: int,
     *     processing_fee_pesewas: int,
     *     gross_pesewas: int,
     *     rate: float
     * }
     */
    public static function breakdown(float|int|string $netAmount, float|int|string $platformFee = 0): array
    {
        $netPesewas = self::toPesewas($netAmount);
        $platformFeePesewas = self::toPesewas($platformFee);
        $grossPesewas = self::grossPesewas($netAmount, $platformFee);

        return [
            'net' => (float) ($netPesewas / 100),
            'platform_fee' => (float) ($platformFeePesewas / 100),
            'processing_fee' => (float) (($grossPesewas - $netPesewas - $platformFeePesewas) / 100),
            'gross' => (float) ($grossPesewas / 100),
            'net_pesewas' => $netPesewas,
            'platform_fee_pesewas' => $platformFeePesewas,
            'processing_fee_pesewas' => $grossPesewas - $netPesewas - $platformFeePesewas,
            'gross_pesewas' => $grossPesewas,
            'rate' => self::rate(),
        ];
    }

    public static function toPesewas(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
