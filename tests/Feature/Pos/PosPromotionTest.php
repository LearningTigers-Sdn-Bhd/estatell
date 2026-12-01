<?php

use App\Actions\Pos\ApplyPosDiscount;
use App\Actions\Pos\ApplyPosPromoCode;
use App\Actions\Pos\BatchCreatePosTables;
use App\Actions\Pos\CreatePosOrder;
use App\Actions\Pos\IssueTableQrSession;
use App\Actions\Pos\SavePosFloor;
use App\Actions\Pos\SavePosPromotion;
use App\Actions\Pos\SettlePosOrder;
use App\Enums\PosDiscountType;
use App\Enums\PosPromotionKind;
use App\Models\PosOrderDiscount;
use App\Models\PosPromotion;
use App\Models\PosTable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/PosOrderSetup.php';

it('applies Happy Hour promotion only during the active local time window and days of week', function () {
    $s = posOrderSetup();
    $s['property']->settings->forceFill(['time_zone' => 'Asia/Kuala_Lumpur'])->save();

    // Monday 16:00 local time (inside 15:00-18:00 Mon-Fri window).
    $this->travelTo(CarbonImmutable::parse('2026-12-07 16:00:00', 'Asia/Kuala_Lumpur'));

    $promo = app(SavePosPromotion::class)($s['manager'], $s['property'], [
        'name' => 'Afternoon Happy Hour',
        'kind' => PosPromotionKind::HappyHour->value,
        'pos_outlet_id' => $s['outlet']->id,
        'discount_type' => 'percent',
        'discount_value' => '20.00',
        'target_type' => 'all',
        'days_of_week' => [1, 2, 3, 4, 5],
        'start_time' => '15:00',
        'end_time' => '18:00',
        'active' => true,
    ]);
    expect($promo->isRefused())->toBeFalse();

    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']); // RM 100.00
    $order->refresh();

    expect($order->discount_total)->toBe('20.00')
        ->and($order->subtotal)->toBe('80.00');

    // Outside the window (20:00 local): a new check gets no Happy Hour discount.
    $this->travelTo(CarbonImmutable::parse('2026-12-07 20:00:00', 'Asia/Kuala_Lumpur'));
    $eveningOrder = posNewOrder($s);
    posAddLine($s, $eveningOrder, $s['steak']);
    $eveningOrder->refresh();

    expect($eveningOrder->discount_total)->toBe('0.00')
        ->and($eveningOrder->subtotal)->toBe('100.00');
});

it('applies BOGO promotion discounting the cheapest eligible unit per bundle', function () {
    $s = posOrderSetup();

    app(SavePosPromotion::class)($s['manager'], $s['property'], [
        'name' => 'Buy 1 Free 1 Mains',
        'kind' => PosPromotionKind::Bogo->value,
        'discount_type' => 'percent',
        'discount_value' => '100.00',
        'buy_quantity' => 1,
        'get_quantity' => 1,
        'target_type' => 'all',
        'active' => true,
    ]);

    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']); // RM 100.00
    expect($order->refresh()->discount_total)->toBe('0.00');

    posAddLine($s, $order, $s['mocha']); // RM 14.00 -> cheapest unit in bundle of 2 is free!
    expect($order->refresh()->discount_total)->toBe('14.00')
        ->and($order->subtotal)->toBe('100.00');
});

it('applies Spend Threshold promotion automatically once minimum spend is reached', function () {
    $s = posOrderSetup();

    app(SavePosPromotion::class)($s['manager'], $s['property'], [
        'name' => 'Spend RM 100 Get RM 15 Off',
        'kind' => PosPromotionKind::SpendThreshold->value,
        'discount_type' => 'amount',
        'discount_value' => '15.00',
        'min_spend' => '100.00',
        'target_type' => 'all',
        'active' => true,
    ]);

    $order = posNewOrder($s);
    posAddLine($s, $order, $s['mocha']); // RM 14.00 -> below threshold
    expect($order->refresh()->discount_total)->toBe('0.00');

    posAddLine($s, $order, $s['steak']); // Total RM 114.00 -> qualifies!
    expect($order->refresh()->discount_total)->toBe('15.00')
        ->and($order->subtotal)->toBe('99.00');
});

it('applies, removes, and tracks usage limits on Promo Codes from register and Table QR', function () {
    $s = posOrderSetup();
    $promo = app(SavePosPromotion::class)($s['manager'], $s['property'], [
        'name' => 'Welcome 10%',
        'kind' => PosPromotionKind::PromoCode->value,
        'code' => 'WELCOME10',
        'discount_type' => 'percent',
        'discount_value' => '10.00',
        'usage_limit' => 1,
        'target_type' => 'all',
        'active' => true,
    ])->model;
    expect($promo)->toBeInstanceOf(PosPromotion::class);

    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']); // RM 100.00

    // Invalid code is refused.
    expect(app(ApplyPosPromoCode::class)($s['property'], $order, 'BOGUS')->refusal)->toBe('promo_code_invalid');

    // Valid code (case-insensitive) applies RM 10.00 discount.
    $applied = app(ApplyPosPromoCode::class)($s['property'], $order, 'welcome10');
    expect($applied->isRefused())->toBeFalse()
        ->and($order->refresh()->promo_code)->toBe('WELCOME10')
        ->and($order->discount_total)->toBe('10.00');

    // Removing code clears the promo discount.
    app(ApplyPosPromoCode::class)($s['property'], $order, null);
    expect($order->refresh()->promo_code)->toBeNull()
        ->and($order->discount_total)->toBe('0.00');

    // Re-apply via register route and settle -> increments usage_count to 1.
    $this->actingAs($s['manager'])
        ->post(route('pos.orders.promo-code', [$s['property']->code, $order->id]), ['code' => 'WELCOME10'])
        ->assertRedirect();
    expect($order->refresh()->discount_total)->toBe('10.00');

    app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [posCash((string) $order->grand_total, '200.00')]);
    expect($promo->refresh()->usage_count)->toBe(1);

    // Second order cannot reuse exhausted code.
    $second = posNewOrder($s);
    posAddLine($s, $second, $s['steak']);
    expect(app(ApplyPosPromoCode::class)($s['property'], $second, 'WELCOME10')->refusal)->toBe('promo_code_limit_reached');

    // Table QR guest promo code route also works when limit allows.
    $promo->forceFill(['usage_limit' => 5])->save();
    $floor = app(SavePosFloor::class)($s['manager'], $s['property'], $s['outlet'], null, 'Main')->model;
    app(BatchCreatePosTables::class)($s['manager'], $s['property'], $floor, 'a', 1, 1, 4);
    $table = PosTable::query()->where('pos_floor_id', $floor->id)->where('code', 'A01')->sole();
    $session = app(IssueTableQrSession::class)($s['manager'], $s['property'], $table)->model;
    $qrOrder = app(CreatePosOrder::class)($s['manager'], $s['property'], $s['shift'], $s['dineIn'], (string) Str::uuid(), 2, null, $table)->model;
    posAddLine($s, $qrOrder, $s['steak']);

    $this->post(route('qr.table.promo', $session->token), ['code' => 'WELCOME10'])
        ->assertRedirect(route('qr.table.show', $session->token));
    expect($qrOrder->refresh()->promo_code)->toBe('WELCOME10')
        ->and($qrOrder->discount_total)->toBe('10.00');
});

it('lets a manual staff discount override automated promotions cleanly', function () {
    $s = posOrderSetup();
    app(SavePosPromotion::class)($s['manager'], $s['property'], [
        'name' => 'Auto 10%',
        'kind' => PosPromotionKind::SpendThreshold->value,
        'discount_type' => 'percent',
        'discount_value' => '10.00',
        'min_spend' => '50.00',
        'target_type' => 'all',
        'active' => true,
    ]);

    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']); // Auto 10% -> RM 10.00
    expect($order->refresh()->discount_total)->toBe('10.00');

    // Manager applies manual RM 25.00 discount -> replaces auto promo without stacking.
    app(ApplyPosDiscount::class)($s['manager'], $s['property'], $order, PosDiscountType::FixedAmount, '25.00', null, 'VIP guest');
    expect($order->refresh()->discount_total)->toBe('25.00')
        ->and(PosOrderDiscount::query()->where('pos_order_id', $order->id)->whereNotNull('pos_promotion_id')->exists())->toBeFalse();
});

it('serves and saves promotions via settings routes', function () {
    $s = posOrderSetup();

    $this->actingAs($s['manager'])
        ->post(route('settings.pos.promotions.store', $s['property']->code), [
            'name' => 'Weekend Deal',
            'kind' => PosPromotionKind::SpendThreshold->value,
            'discount_type' => 'percent',
            'discount_value' => '15.00',
            'min_spend' => '80.00',
            'target_type' => 'all',
            'active' => true,
        ])
        ->assertRedirect();

    $created = PosPromotion::query()->where('property_id', $s['property']->id)->sole();
    expect($created->name)->toBe('Weekend Deal');

    $this->actingAs($s['manager'])
        ->get(route('settings.pos.promotions.index', $s['property']->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/pos/promotions')
            ->has('promotions', 1)
            ->where('promotions.0.name', 'Weekend Deal'));
});
