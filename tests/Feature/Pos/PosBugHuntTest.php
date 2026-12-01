<?php

use App\Actions\Pos\ApplyPosDiscount;
use App\Actions\Pos\ApplyPosPromoCode;
use App\Actions\Pos\ChangePosPaymentMethod;
use App\Actions\Pos\ConfirmPosDynamicQr;
use App\Actions\Pos\FireOrderLines;
use App\Actions\Pos\HoldOrderCourse;
use App\Actions\Pos\ReceivePosPurchaseOrder;
use App\Actions\Pos\RefundPosOrder;
use App\Actions\Pos\SavePosComboSlots;
use App\Actions\Pos\SavePosIngredient;
use App\Actions\Pos\SavePosItem;
use App\Actions\Pos\SavePosMenuSchedule;
use App\Actions\Pos\SavePosRecipe;
use App\Actions\Pos\SettlePosOrder;
use App\Actions\Pos\SplitPosOrder;
use App\Actions\Pos\VoidPosOrder;
use App\Data\Pos\PosItemInputData;
use App\Data\Pos\PosItemVariantInputData;
use App\Data\Pos\PosMenuScheduleInputData;
use App\Data\Pos\PosRefundLineInputData;
use App\Data\Pos\PosTenderInputData;
use App\Enums\PosDiscountType;
use App\Enums\PosDynamicQrStatus;
use App\Enums\PosKitchenStatus;
use App\Enums\PosOnlinePaymentStatus;
use App\Enums\PosPaymentStatus;
use App\Enums\PosPromotionKind;
use App\Enums\PosPurchaseOrderStatus;
use App\Enums\PosTenderType;
use App\Models\PosDynamicQr;
use App\Models\PosOnlinePayment;
use App\Models\PosOrder;
use App\Models\PosOrderPayment;
use App\Models\PosPromotion;
use App\Models\PosPurchaseOrder;
use App\Models\PosPurchaseOrderLine;
use App\Models\PosStockMovement;
use App\Models\PosSupplier;
use App\Models\PosVoidReason;
use App\Models\User;
use App\Notifications\PosPaymentUnapplied;
use App\Services\Pos\PosMenuAvailability;
use App\Services\Pos\PosPromotionEvaluator;
use App\Services\Pos\PosShiftCashTotals;
use App\Services\Pos\UnappliedPosPayments;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/PosOrderSetup.php';

it('reads a menu schedule in the property time zone, not UTC', function () {
    $s = posOrderSetup();
    $s['property']->settings->forceFill(['time_zone' => 'Asia/Kuala_Lumpur'])->save();
    app(SavePosMenuSchedule::class)($s['manager'], $s['property'], $s['outlet'], null, new PosMenuScheduleInputData('Breakfast', 127, '06:00', '11:00', itemIds: [$s['mocha']->pos_item_id]));

    $sellable = fn (string $utc) => app(PosMenuAvailability::class)->sellable($s['outlet']->fresh(), $s['mocha']->item, Carbon::parse($utc, 'UTC'));

    // 00:30 UTC is 08:30 in Kuala Lumpur; 08:30 UTC is 16:30 there.
    expect($sellable('2026-11-25 00:30:00'))->toBeTrue()
        ->and($sellable('2026-11-25 08:30:00'))->toBeFalse();
});

it('sends held courses to the kitchen when the check is paid', function () {
    $s = posOrderSetup();
    $order = posNewOrder($s);
    $main = posAddLine($s, $order, $s['steak'], 1, ['courseNumber' => 2]);
    app(HoldOrderCourse::class)($s['manager'], $s['property'], $order, 2);

    $result = app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [posCard((string) $order->fresh()->grand_total)]);

    expect($result->refusal)->toBeNull()
        ->and($main->fresh()->kitchen_status)->toBe(PosKitchenStatus::Fired);
});

it('puts recipe ingredients back when a whole order is voided with stock return', function () {
    $s = posOrderSetup();
    $rice = app(SavePosIngredient::class)($s['manager'], $s['property'], 'Rice', 'g', 'kg', '1000', null, null, true)->model;
    app(SavePosRecipe::class)($s['manager'], $s['property'], $s['steak'], [$rice->id => '180']);
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    app(FireOrderLines::class)($s['manager'], $s['property'], $order);
    $reason = PosVoidReason::factory()->create(['property_id' => $s['property']->id, 'active' => true]);

    app(VoidPosOrder::class)($s['manager'], $s['property'], $order, $reason, returnStock: true, approver: $s['manager']);

    expect((float) PosStockMovement::query()->where('pos_ingredient_id', $rice->id)->sum('quantity_delta'))->toBe(0.0);
});

it('keeps the tip when the tender of a paid check is changed', function () {
    $s = posOrderSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [new PosTenderInputData(PosTenderType::Card, (string) $order->fresh()->grand_total, reference: 'A1', tipAmount: '5.00')]);
    $payment = PosOrderPayment::query()->where('pos_order_id', $order->id)->sole();

    $result = app(ChangePosPaymentMethod::class)($s['manager'], $s['property'], $order, $payment, PosTenderType::Cash, approver: $s['manager']);

    expect($result->refusal)->toBeNull()
        ->and(PosOrderPayment::query()->where('pos_order_id', $order->id)->where('status', PosPaymentStatus::Captured->value)->sole()->tip_amount)->toBe('5.00');
});

it('shows only one bill discount after it is replaced', function () {
    $s = posOrderSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);

    foreach (['10', '20'] as $percent) {
        app(ApplyPosDiscount::class)($s['manager'], $s['property'], $order, PosDiscountType::FixedPercent, $percent, null, 'Staff meal');
    }

    expect($order->discounts()->count())->toBe(1);
});

it('lets a check with an automatic promotion be split', function () {
    $s = posOrderSetup();
    PosPromotion::factory()->create(['property_id' => $s['property']->id, 'pos_outlet_id' => $s['outlet']->id, 'kind' => PosPromotionKind::HappyHour, 'discount_type' => 'percent', 'discount_value' => '10', 'target_type' => 'all', 'active' => true, 'code' => null, 'starts_at' => null, 'ends_at' => null, 'days_of_week' => null, 'start_time' => null, 'end_time' => null, 'min_spend' => null, 'usage_limit' => null]);
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    $mocha = posAddLine($s, $order, $s['mocha']);
    expect($order->discounts()->count())->toBe(1);

    $result = app(SplitPosOrder::class)($s['manager'], $s['property'], $order, [$mocha->id], (string) Str::uuid());

    expect($result->refusal)->toBeNull()
        ->and($result->model->discounts()->count())->toBe(1)
        ->and($order->discounts()->count())->toBe(1);
});

it('writes nothing when one line of a purchase order cannot be received', function () {
    $s = posOrderSetup();
    $ingredient = fn (string $name) => app(SavePosIngredient::class)($s['manager'], $s['property'], $name, 'g', 'kg', '1000', null, null, true)->model;
    $po = PosPurchaseOrder::factory()->create(['property_id' => $s['property']->id, 'pos_outlet_id' => $s['outlet']->id, 'pos_supplier_id' => PosSupplier::factory()->create(['property_id' => $s['property']->id])->id, 'status' => PosPurchaseOrderStatus::Ordered]);
    $lines = collect([$ingredient('Rice'), $ingredient('Egg')])->map(fn ($row) => PosPurchaseOrderLine::factory()->create(['pos_purchase_order_id' => $po->id, 'pos_ingredient_id' => $row->id, 'quantity_ordered' => '2', 'unit_cost' => '5']));

    $result = app(ReceivePosPurchaseOrder::class)($s['manager'], $s['property'], $po, [$lines[1]->id => ['quantity_received' => '-1']]);

    expect($result->refusal)->toBe('quantity_invalid')
        ->and(PosStockMovement::query()->count())->toBe(0);
});

it('keeps an overnight promotion on the day it started', function () {
    // 2026-11-27 is a Friday.
    $promotion = new PosPromotion(['active' => true, 'days_of_week' => [5], 'start_time' => '22:00', 'end_time' => '02:00']);
    $active = fn (string $at) => app(PosPromotionEvaluator::class)->isActiveNow($promotion, CarbonImmutable::parse($at));

    expect($active('2026-11-27 23:00'))->toBeTrue()
        ->and($active('2026-11-28 01:00'))->toBeTrue()
        ->and($active('2026-11-27 01:00'))->toBeFalse()
        ->and($active('2026-11-28 23:00'))->toBeFalse();
});

it('needs the register for a refund when the outlet wants two people', function () {
    $s = posOrderSetup();
    $order = posNewOrder($s);
    $line = posAddLine($s, $order, $s['steak']);
    app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [posCard((string) $order->fresh()->grand_total)]);
    $s['outlet']->forceFill(['require_dual_control' => true])->save();

    $this->actingAs($s['manager'])->post(route('finance.pos-orders.refund', [$s['property']->code, $order->id]), ['reason' => 'Wrong dish', 'lines' => [['order_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();

    expect(PosOrder::query()->where('refund_for_order_id', $order->id)->exists())->toBeFalse();
});

it('lists a dynamic DuitNow payment that arrives after the check was voided', function () {
    Notification::fake();
    $s = posOrderSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    $qr = PosDynamicQr::factory()->create(['property_id' => $s['property']->id, 'pos_outlet_id' => $s['outlet']->id, 'pos_order_id' => $order->id, 'pos_register_id' => null, 'status' => PosDynamicQrStatus::Pending, 'amount' => '116.00']);
    app(VoidPosOrder::class)($s['manager'], $s['property'], $order, PosVoidReason::factory()->create(['property_id' => $s['property']->id, 'active' => true]), approver: $s['manager']);

    foreach ([1, 2] as $delivery) {
        app(ConfirmPosDynamicQr::class)($qr->payment_mode, $qr->provider_qr_id, 'pay_after_void');
    }

    expect(app(UnappliedPosPayments::class)->for($s['property']))->toHaveCount(1);
    Notification::assertSentToTimes($s['manager'], PosPaymentUnapplied::class, 1);
});

it('keeps a cash tip in the drawer: due at the till and expected at close', function () {
    $s = posOrderSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    $total = (string) $order->fresh()->grand_total;
    $before = app(PosShiftCashTotals::class)->for($s['shift'])['expected_cash'];

    app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [new PosTenderInputData(PosTenderType::Cash, $total, tenderedAmount: '200.00', tipAmount: '5.00')]);

    $payment = PosOrderPayment::query()->where('pos_order_id', $order->id)->sole();
    $taken = BigDecimal::of($total)->plus($payment->rounding_adjustment)->plus('5.00')->toScale(2);

    expect($payment->change_amount)->toBe((string) BigDecimal::of('200.00')->minus($taken))
        ->and((string) BigDecimal::of(app(PosShiftCashTotals::class)->for($s['shift'])['expected_cash'])->minus($before)->toScale(2))->toBe((string) $taken);
});

function posCapPromotion(array $s, array $extra = []): PosPromotion
{
    return PosPromotion::factory()->create(array_merge(['property_id' => $s['property']->id, 'pos_outlet_id' => $s['outlet']->id, 'kind' => PosPromotionKind::PromoCode, 'code' => 'SAVE10', 'discount_type' => 'percent', 'discount_value' => '10', 'target_type' => 'all', 'active' => true, 'starts_at' => null, 'ends_at' => null, 'days_of_week' => null, 'start_time' => null, 'end_time' => null, 'min_spend' => null, 'usage_limit' => null, 'usage_count' => 0], $extra));
}

it('needs a manager for a promo code once a pre-bill was printed', function () {
    $s = posOrderSetup();
    posCapPromotion($s);
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    $order->forceFill(['prebill_print_count' => 1])->save();
    $apply = fn (?User $approver) => app(ApplyPosPromoCode::class)($s['property'], $order, 'SAVE10', $s['manager'], $approver);

    expect($apply(null)->refusal)->toBe('approval_required')
        ->and($apply($s['manager'])->refusal)->toBeNull();
});

it('never uses a promo code past its limit, and shows the new total', function () {
    $s = posOrderSetup();
    $promotion = posCapPromotion($s, ['usage_limit' => 1]);
    $orders = collect([1, 2])->map(function () use ($s) {
        $order = posNewOrder($s);
        posAddLine($s, $order, $s['steak']);
        app(ApplyPosPromoCode::class)($s['property'], $order, 'SAVE10', $s['manager']);

        return $order->fresh();
    });
    $pay = fn (PosOrder $order) => app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [posCard((string) $order->grand_total)]);

    expect($pay($orders[0])->refusal)->toBeNull()
        ->and($pay($orders[1])->refusal)->toBe('promo_limit_reached_repriced')
        ->and($promotion->fresh()->usage_count)->toBe(1)
        ->and((float) $orders[1]->fresh()->grand_total)->toBeGreaterThan((float) $orders[1]->grand_total)
        ->and($pay($orders[1]->fresh())->refusal)->toBeNull();
});

it('does not add a promotion to an offline sale the guest already paid for', function () {
    $s = posOrderSetup();
    posCapPromotion($s, ['kind' => PosPromotionKind::HappyHour, 'code' => null]);
    $order = posNewOrder($s);
    $order->forceFill(['snapshot_version' => 'offline-menu'])->save();
    posAddLine($s, $order, $s['steak']);

    expect($order->discounts()->count())->toBe(0);
});

it('brings the whole combo back when the combo line is refunded', function () {
    $s = posOrderSetup();
    $rice = app(SavePosIngredient::class)($s['manager'], $s['property'], 'Rice', 'g', 'kg', '1000', null, null, true)->model;
    app(SavePosRecipe::class)($s['manager'], $s['property'], $s['pasta'], [$rice->id => '180']);
    $combo = app(SavePosItem::class)($s['manager'], $s['property'], new PosItemInputData('Set Lunch', $s['category']->id, [new PosItemVariantInputData('20.00')]))->model;
    app(SavePosComboSlots::class)($s['manager'], $s['property'], $combo, [['name' => 'Main', 'min' => 1, 'max' => 1, 'options' => [['variantId' => $s['pasta']->id, 'upcharge' => '2.00']]]]);
    $order = posNewOrder($s);
    $slot = $combo->refresh()->comboSlots()->sole();
    $parent = posAddLine($s, $order, $combo->variants->first(), 1, ['comboSelections' => [$slot->id => [$s['pasta']->id]]]);
    app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [posCard((string) $order->fresh()->grand_total)]);

    $result = app(RefundPosOrder::class)($s['manager'], $s['property'], $order, [new PosRefundLineInputData($parent->id, 1, true)], 'Wrong set', (string) Str::uuid(), $s['manager']);

    expect($result->refusal)->toBeNull()
        ->and($result->model->grand_total)->toBe($order->fresh()->grand_total)
        ->and((float) PosStockMovement::query()->where('pos_ingredient_id', $rice->id)->sum('quantity_delta'))->toBe(0.0);
});

it('flags online payments that were stuck before this fix', function () {
    $s = posOrderSetup();
    $order = posNewOrder($s);
    $stuck = PosOnlinePayment::factory()->create(['property_id' => $s['property']->id, 'pos_outlet_id' => $s['outlet']->id, 'pos_order_id' => $order->id, 'pos_qr_session_id' => null, 'status' => PosOnlinePaymentStatus::Paid, 'gateway_payment_id' => 'pay_stuck']);

    (require database_path('migrations/2026_12_01_160000_flag_stuck_pos_online_payments.php'))->up();

    expect($stuck->fresh()->status)->toBe(PosOnlinePaymentStatus::Unapplied);
});
