<?php

declare(strict_types=1);

use App\Services\PaystackFeeCalculator;

uses(Tests\TestCase::class);

/**
 * What Paystack keeps from a gross charge at the configured rate, rounded to the pesewa as Paystack settles it.
 */
function paystack_fee_pesewas(int $grossPesewas): int
{
    return (int) round($grossPesewas * PaystackFeeCalculator::rate());
}

it('grosses up a ticket so the buyer covers the 1.95% processing fee', function () {
    // 100.00 / (1 - 0.0195) = 101.989..., rounded up to the pesewa.
    expect(PaystackFeeCalculator::grossPesewas(100))
        ->toBe(10_199)
        ->and(PaystackFeeCalculator::gross(100))
        ->toBe(101.99);
});

it('adds the platform fee before grossing up', function () {
    // (50.00 + 2.00) / 0.9805 = 53.034..., rounded up.
    expect(PaystackFeeCalculator::grossPesewas(50, 2))->toBe(5_304);
});

it('charges nothing for free tickets', function () {
    expect(PaystackFeeCalculator::grossPesewas(0))
        ->toBe(0)
        ->and(PaystackFeeCalculator::breakdown(0)['gross_pesewas'])
        ->toBe(0);
});

it('never leaves the organiser short after Paystack takes its fee', function (float $net, float $platformFee) {
    $breakdown = PaystackFeeCalculator::breakdown($net, $platformFee);
    $gross = $breakdown['gross_pesewas'];
    $kept = $breakdown['net_pesewas'] + $breakdown['platform_fee_pesewas'];

    // Zero net loss, overcharging the buyer by at most a pesewa (Paystack rounds its fee to the nearest one).
    expect($gross - paystack_fee_pesewas($gross))
        ->toBeGreaterThanOrEqual($kept)
        ->and($gross - paystack_fee_pesewas($gross) - $kept)
        ->toBeLessThanOrEqual(1);
})->with([
    'GHS 10' => [10.00, 0],
    'GHS 25.50' => [25.50, 0],
    'GHS 50 + fee' => [50.00, 2.00],
    'GHS 100' => [100.00, 0],
    'GHS 250 + fee' => [250.00, 5.00],
    'GHS 500' => [500.00, 0],
]);

it('reconciles every component of the breakdown to the gross charge', function () {
    $breakdown = PaystackFeeCalculator::breakdown('199.99', '3.50');

    expect($breakdown['net_pesewas'] + $breakdown['platform_fee_pesewas'] + $breakdown['processing_fee_pesewas'])
        ->toBe($breakdown['gross_pesewas'])
        ->and($breakdown['net'])
        ->toBe(199.99)
        ->and($breakdown['platform_fee'])
        ->toBe(3.5)
        ->and($breakdown['rate'])
        ->toBe(0.0195)
        ->and($breakdown['basis_points'])
        ->toBe(195);
});

it('converts amounts to pesewas without floating point drift', function () {
    expect(PaystackFeeCalculator::toPesewas('0.29'))
        ->toBe(29)
        ->and(PaystackFeeCalculator::toPesewas(19.99))
        ->toBe(1_999);
});

it('matches the shared fee fixture that the browser formula is also tested against', function () {
    /** @var array{basis: int, scale: int, rate: float, basis_points: int, cases: list<array<string, int>>, custom_rate_cases: list<array{rate: float, basis_points: int, basis: int, scale: int, cases: list<array<string, int>>}>} $fixture */
    $fixture = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/paystack-fees.json'), true);

    config([
        'payments.paystack.fee_percentage' => $fixture['rate'],
        'payments.paystack.fee_basis_points' => $fixture['basis_points'],
    ]);

    expect(PaystackFeeCalculator::denominatorBasis())
        ->toBe($fixture['basis'])
        ->and(PaystackFeeCalculator::SCALE)
        ->toBe($fixture['scale'])
        ->and(PaystackFeeCalculator::basisPoints())
        ->toBe($fixture['basis_points']);

    foreach ($fixture['cases'] as $case) {
        $breakdown = PaystackFeeCalculator::breakdown($case['net_pesewas'] / 100, $case['platform_fee_pesewas'] / 100);

        expect($breakdown['gross_pesewas'])
            ->toBe($case['gross_pesewas'], 'gross for net ' . $case['net_pesewas'])
            ->and($breakdown['processing_fee_pesewas'])
            ->toBe($case['processing_fee_pesewas'], 'fee for net ' . $case['net_pesewas']);
    }
});

it('supports configured higher rates and never shorts the target net', function (float $rate, ?int $basisPoints) {
    config([
        'payments.paystack.fee_percentage' => $rate,
        'payments.paystack.fee_basis_points' => $basisPoints,
    ]);

    $breakdown = PaystackFeeCalculator::breakdown(50.00);

    expect($breakdown['gross_pesewas'])
        ->toBe(5_153)
        ->and($breakdown['processing_fee_pesewas'])
        ->toBe(153)
        ->and(
            $breakdown['gross_pesewas']
            - PaystackFeeCalculator::expectedPaystackFeePesewas($breakdown['gross_pesewas']),
        )
        ->toBeGreaterThanOrEqual(5_000);
})->with([
    'percentage config' => [0.0296, null],
    'basis points config' => [0.0195, 296],
]);

it('matches custom configured rate fixture cases', function () {
    /** @var array{custom_rate_cases: list<array{rate: float, basis_points: int, basis: int, scale: int, cases: list<array<string, int>>}>} $fixture */
    $fixture = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/paystack-fees.json'), true);

    foreach ($fixture['custom_rate_cases'] as $group) {
        config([
            'payments.paystack.fee_percentage' => $group['rate'],
            'payments.paystack.fee_basis_points' => $group['basis_points'],
        ]);

        expect(PaystackFeeCalculator::denominatorBasis())->toBe($group['basis']);

        foreach ($group['cases'] as $case) {
            $breakdown = PaystackFeeCalculator::breakdown(
                $case['net_pesewas'] / 100,
                $case['platform_fee_pesewas'] / 100,
            );
            $actualGatewayFee = PaystackFeeCalculator::expectedPaystackFeePesewas($breakdown['gross_pesewas']);

            expect($breakdown['gross_pesewas'])
                ->toBe($case['gross_pesewas'])
                ->and($breakdown['processing_fee_pesewas'])
                ->toBe($case['processing_fee_pesewas'])
                ->and($actualGatewayFee)
                ->toBe($case['expected_gateway_fee_pesewas'])
                ->and($breakdown['gross_pesewas'] - $actualGatewayFee)
                ->toBeGreaterThanOrEqual($breakdown['net_pesewas'] + $breakdown['platform_fee_pesewas']);
        }
    }
});

it('never under-collects across representative configured rates', function (
    float $rate,
    int $netPesewas,
    int $platformFeePesewas,
) {
    config([
        'payments.paystack.fee_percentage' => $rate,
        'payments.paystack.fee_basis_points' => null,
    ]);

    $breakdown = PaystackFeeCalculator::breakdown($netPesewas / 100, $platformFeePesewas / 100);
    $gross = $breakdown['gross_pesewas'];
    $target = $breakdown['net_pesewas'] + $breakdown['platform_fee_pesewas'];

    expect($gross - PaystackFeeCalculator::expectedPaystackFeePesewas($gross))->toBeGreaterThanOrEqual($target);
})->with([
    [0.0195, 5_000, 0],
    [0.0195, 10_000, 200],
    [0.0296, 5_000, 0],
    [0.0296, 10_000, 0],
    [0.0296, 22_650, 0],
    [0.035, 5_000, 0],
    [0.035, 12_345, 678],
]);

it('supports a flat fee and optional cap in integer pesewas', function (): void {
    config()->set('payments.paystack.fee_basis_points', 195);
    config()->set('payments.paystack.fee_flat_pesewas', 50);
    config()->set('payments.paystack.fee_cap_pesewas', null);

    $breakdown = PaystackFeeCalculator::breakdown(50.00);

    expect($breakdown['gross_pesewas'])
        ->toBe(5_151)
        ->and($breakdown['processing_fee_pesewas'])
        ->toBe(151)
        ->and(PaystackFeeCalculator::expectedPaystackFeePesewas(5_151))
        ->toBe(150);

    config()->set('payments.paystack.fee_cap_pesewas', 100);
    $capped = PaystackFeeCalculator::breakdown(100.00);

    expect($capped['processing_fee_pesewas'])->toBe(100)->and($capped['gross_pesewas'])->toBe(10_100);
});

it('forward-verifies a boundary where the first ceil would under-collect by one pesewa', function (): void {
    config()->set('payments.paystack.fee_basis_points', 300);
    config()->set('payments.paystack.fee_flat_pesewas', 0);
    config()->set('payments.paystack.fee_cap_pesewas', null);

    $gross = PaystackFeeCalculator::grossPesewas(33.00);

    expect($gross)
        ->toBe(3_403)
        ->and($gross - PaystackFeeCalculator::expectedPaystackFeePesewas($gross))
        ->toBeGreaterThanOrEqual(3_300);
});

it('supports merchant/platform absorbs modes without grossing up the buyer', function (): void {
    config()->set('payments.paystack.fee_basis_points', 195);
    config()->set('payments.paystack.fee_flat_pesewas', 0);
    config()->set('payments.paystack.fee_cap_pesewas', null);

    config()->set('payments.paystack.fee_bearer', 'merchant_absorbs');
    $merchant = PaystackFeeCalculator::breakdown(50.00);

    expect($merchant['gross_pesewas'])
        ->toBe(5_000)
        ->and($merchant['processing_fee_pesewas'])
        ->toBe(0)
        ->and($merchant['fee_bearer_mode'])
        ->toBe('merchant_absorbs');

    config()->set('payments.paystack.fee_bearer', 'platform_absorbs');
    $platform = PaystackFeeCalculator::breakdown(100.00);

    expect($platform['gross_pesewas'])
        ->toBe(10_000)
        ->and($platform['processing_fee_pesewas'])
        ->toBe(0)
        ->and($platform['fee_bearer_mode'])
        ->toBe('platform_absorbs');
});

it('keeps zero/free amounts free so discounted checkouts bypass Paystack math', function (): void {
    config()->set('payments.paystack.fee_basis_points', 296);
    config()->set('payments.paystack.fee_flat_pesewas', 100);
    config()->set('payments.paystack.fee_bearer', 'buyer_grossup');

    expect(PaystackFeeCalculator::breakdown(0.00))
        ->toMatchArray([
            'net_pesewas' => 0,
            'processing_fee_pesewas' => 0,
            'gross_pesewas' => 0,
        ])
        ->and(PaystackFeeCalculator::grossPesewas(-1))
        ->toBe(0);
});
