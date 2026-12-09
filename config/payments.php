<?php

declare(strict_types=1);

return [
    'currency' => env('PAYMENTS_CURRENCY', 'GHS'),

    'paystack' => [
        // Decimal rate (0.0195 = 1.95%). Used when fee_basis_points is not set.
        'fee_percentage' => (float) env('PAYSTACK_FEE_PERCENTAGE', 0.0195),

        // Exact integer basis points (195 = 1.95%). Takes precedence when provided.
        'fee_basis_points' =>
            env('PAYSTACK_FEE_BASIS_POINTS') !== null && env('PAYSTACK_FEE_BASIS_POINTS') !== ''
                ? (int) env('PAYSTACK_FEE_BASIS_POINTS')
                : null,

        // Optional flat fee in pesewas added before percentage is applied.
        'fee_flat_pesewas' => (int) env('PAYSTACK_FEE_FLAT_PESEWAS', 0),

        // Optional cap in pesewas. Null disables the cap.
        'fee_cap_pesewas' =>
            env('PAYSTACK_FEE_CAP_PESEWAS') !== null && env('PAYSTACK_FEE_CAP_PESEWAS') !== ''
                ? (int) env('PAYSTACK_FEE_CAP_PESEWAS')
                : null,

        // buyer_grossup | merchant_absorbs | platform_absorbs
        'fee_bearer' => env('PAYSTACK_FEE_BEARER', 'buyer_grossup'),

        'settlement_currency' => env('PAYSTACK_SETTLEMENT_CURRENCY', 'GHS'),

        // pesewa_ceil_forward_verify: integer ceiling + forward verification.
        'rounding' => env('PAYSTACK_FEE_ROUNDING', 'pesewa_ceil_forward_verify'),
    ],
];
