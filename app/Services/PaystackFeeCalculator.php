<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Paystack surcharge math engine.
 *
 * All decisions use integer pesewas. Buyer gross-up is forward-verified so the retention target is never shorted.
 */
class PaystackFeeCalculator
{
    /**
     * @deprecated Use rate(). Kept for backward compatibility.
     */
    public const RATE = 0.0195;

    /**
     * @deprecated Use denominatorBasis(). Kept for backward compatibility.
     */
    public const int DENOMINATOR_BASIS = 9805;

    public const int SCALE = 10_000;

    private const int DEFAULT_BASIS_POINTS = 195;

    private const int MAX_FORWARD_STEPS = 500;

    public static function basisPoints(): int
    {
        $configured = config('payments.paystack.fee_basis_points');

        $basisPoints = is_numeric($configured)
            ? (int) $configured
            : (int) round(
                (float) config('payments.paystack.fee_percentage', self::DEFAULT_BASIS_POINTS / self::SCALE)
                * self::SCALE,
            );

        if ($basisPoints <= 0 || $basisPoints >= self::SCALE) {
            return self::DEFAULT_BASIS_POINTS;
        }

        return $basisPoints;
    }

    public static function rate(): float
    {
        return self::basisPoints() / self::SCALE;
    }

    public static function denominatorBasis(): int
    {
        return self::SCALE - self::basisPoints();
    }

    public static function flatFeePesewas(): int
    {
        return max(0, (int) config('payments.paystack.fee_flat_pesewas', 0));
    }

    public static function capPesewas(): ?int
    {
        $cap = config('payments.paystack.fee_cap_pesewas');

        if ($cap === null || $cap === '') {
            return null;
        }

        $cap = (int) $cap;

        return $cap > 0 ? $cap : null;
    }

    public static function bearerMode(): string
    {
        $mode = (string) config('payments.paystack.fee_bearer', 'buyer_grossup');

        return in_array($mode, ['buyer_grossup', 'merchant_absorbs', 'platform_absorbs'], true)
            ? $mode
            : 'buyer_grossup';
    }

    public static function grossPesewas(float|int|string $netAmount, float|int|string $platformFee = 0): int
    {
        return self::breakdown($netAmount, $platformFee)['gross_pesewas'];
    }

    public static function gross(float|int|string $netAmount, float|int|string $platformFee = 0): float
    {
        return (float) (self::grossPesewas($netAmount, $platformFee) / 100);
    }

    public static function expectedPaystackFeePesewas(int $grossPesewas): int
    {
        if ($grossPesewas <= 0) {
            return 0;
        }

        $cap = self::capPesewas();
        $flat = self::flatFeePesewas();

        if ($cap !== null && $cap <= $flat) {
            return $cap;
        }

        $fee = (int) round($grossPesewas * self::rate()) + $flat;

        if ($cap !== null) {
            $fee = min($fee, $cap);
        }

        return max(0, $fee);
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
     *     rate: float,
     *     basis_points: int,
     *     flat_fee_pesewas: int,
     *     cap_pesewas: int|null,
     *     fee_bearer_mode: string
     * }
     */
    public static function breakdown(float|int|string $netAmount, float|int|string $platformFee = 0): array
    {
        $netPesewas = self::toPesewas($netAmount);
        $platformFeePesewas = self::toPesewas($platformFee);
        $basePesewas = $netPesewas + $platformFeePesewas;

        if ($basePesewas <= 0) {
            return self::zeroBreakdown($netPesewas, $platformFeePesewas);
        }

        $grossPesewas = self::grossForBase($basePesewas);
        $processingFeePesewas = max(0, $grossPesewas - $basePesewas);

        if (self::bearerMode() !== 'buyer_grossup') {
            $grossPesewas = $basePesewas;
            $processingFeePesewas = 0;
        }

        return [
            'net' => (float) ($netPesewas / 100),
            'platform_fee' => (float) ($platformFeePesewas / 100),
            'processing_fee' => (float) ($processingFeePesewas / 100),
            'gross' => (float) ($grossPesewas / 100),
            'net_pesewas' => $netPesewas,
            'platform_fee_pesewas' => $platformFeePesewas,
            'processing_fee_pesewas' => $processingFeePesewas,
            'gross_pesewas' => $grossPesewas,
            'rate' => self::rate(),
            'basis_points' => self::basisPoints(),
            'flat_fee_pesewas' => self::flatFeePesewas(),
            'cap_pesewas' => self::capPesewas(),
            'fee_bearer_mode' => self::bearerMode(),
        ];
    }

    /**
     * @return array{rate: float, basis_points: int, flat_fee_pesewas: int, cap_pesewas: int|null, bearer_mode: string, rounding: string, currency: string}
     */
    public static function snapshot(): array
    {
        return [
            'rate' => self::rate(),
            'basis_points' => self::basisPoints(),
            'flat_fee_pesewas' => self::flatFeePesewas(),
            'cap_pesewas' => self::capPesewas(),
            'bearer_mode' => self::bearerMode(),
            'rounding' => (string) config('payments.paystack.rounding', 'pesewa_ceil_forward_verify'),
            'currency' => (string) config('payments.currency', 'GHS'),
        ];
    }

    public static function toPesewas(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private static function grossForBase(int $basePesewas): int
    {
        $cap = self::capPesewas();
        $flat = self::flatFeePesewas();
        $basis = self::denominatorBasis();

        $grossPesewas = intdiv((($basePesewas + $flat) * self::SCALE) + ($basis - 1), $basis);

        $steps = 0;
        while (($grossPesewas - self::expectedPaystackFeePesewas($grossPesewas)) < $basePesewas) {
            $grossPesewas++;
            $steps++;

            if ($steps > self::MAX_FORWARD_STEPS) {
                break;
            }
        }

        if ($cap !== null && self::expectedPaystackFeePesewas($grossPesewas) === $cap) {
            $grossPesewas = $basePesewas + $cap;
        }

        return $grossPesewas;
    }

    /**
     * @return array{net: float, platform_fee: float, processing_fee: float, gross: float, net_pesewas: int, platform_fee_pesewas: int, processing_fee_pesewas: int, gross_pesewas: int, rate: float, basis_points: int, flat_fee_pesewas: int, cap_pesewas: int|null, fee_bearer_mode: string}
     */
    private static function zeroBreakdown(int $netPesewas, int $platformFeePesewas): array
    {
        $grossPesewas = max(0, $netPesewas + $platformFeePesewas);

        return [
            'net' => (float) ($netPesewas / 100),
            'platform_fee' => (float) ($platformFeePesewas / 100),
            'processing_fee' => 0.0,
            'gross' => (float) ($grossPesewas / 100),
            'net_pesewas' => $netPesewas,
            'platform_fee_pesewas' => $platformFeePesewas,
            'processing_fee_pesewas' => 0,
            'gross_pesewas' => $grossPesewas,
            'rate' => self::rate(),
            'basis_points' => self::basisPoints(),
            'flat_fee_pesewas' => self::flatFeePesewas(),
            'cap_pesewas' => self::capPesewas(),
            'fee_bearer_mode' => self::bearerMode(),
        ];
    }
}
