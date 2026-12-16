<?php

use App\Models\Offer;
use App\Services\Offers\OfferService;

it('computes percent discount', function () {
    $service = app(OfferService::class);
    $offer = new Offer(['type' => 'percent', 'value' => 10, 'is_active' => true]);

    expect($service->discountedNet(100.0, $offer))
        ->toBe(90.0)
        ->and($service->discountAmount(100.0, $offer))
        ->toBe(10.0);
});

it('computes fixed discount', function () {
    $service = app(OfferService::class);
    $offer = new Offer(['type' => 'fixed', 'value' => 5, 'is_active' => true]);

    expect($service->discountedNet(100.0, $offer))->toBe(95.0)->and($service->discountAmount(100.0, $offer))->toBe(5.0);
});

it('clamps discount to zero net', function () {
    $service = app(OfferService::class);
    $offer = new Offer(['type' => 'fixed', 'value' => 200, 'is_active' => true]);

    expect($service->discountedNet(100.0, $offer))->toBe(0.0);
});

it('respects applicable ticket types', function () {
    $service = app(OfferService::class);
    $offer = new Offer(['type' => 'percent', 'value' => 10, 'is_active' => true, 'applicable_ticket_type_ids' => [2]]);

    // ticket type 1 not applicable -> no discount
    expect($service->discountedNet(100.0, $offer, [1]))->toBe(100.0);
    // ticket type 2 applicable -> discount
    expect($service->discountedNet(100.0, $offer, [2]))->toBe(90.0);
});

it('respects min order value', function () {
    $service = app(OfferService::class);
    $offer = new Offer(['type' => 'percent', 'value' => 10, 'is_active' => true, 'min_order_value_pesewas' => 20000]);

    // net 100 (10000 pesewas) < min 20000 -> no discount
    expect($service->discountedNet(100.0, $offer))->toBe(100.0);
});

it('treats inactive and maxed offers as not currently valid', function () {
    expect(new Offer(['is_active' => false])->isCurrentlyValid())
        ->toBeFalse()
        ->and(new Offer(['is_active' => true, 'max_uses' => 1, 'uses_count' => 1])->isCurrentlyValid())
        ->toBeFalse();
});
