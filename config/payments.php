<?php

declare(strict_types=1);

return [
    'paystack' => [
        // Buyer-pays processing fee rate. Default 0.0195 = 1.95%.
        // Superadmin can override via PAYSTACK_FEE_PERCENTAGE.
        'fee_percentage' => (float) env('PAYSTACK_FEE_PERCENTAGE', 0.0195),
    ],

    'pay_later' => [
        // Saved unpaid pay-later registrations older than this are cancelled by the scheduler task.
        'stale_after_days' => max(1, (int) env('PAY_LATER_STALE_AFTER_DAYS', 30)),
    ],
];
