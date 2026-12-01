<?php

namespace App\Actions\Pos;

use App\Enums\PosKitchenStatus;
use App\Enums\PosOrderLineKind;
use App\Enums\PosOrderStatus;
use App\Enums\PosPromotionKind;
use App\Models\PosOrder;
use App\Models\PosPromotion;
use App\Models\Property;
use App\Models\User;
use App\Services\Pos\PosPromotionEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Validates and applies (or removes) a promo/coupon code on an open POS order, recalculating the check totals
 * immediately. Works for both register staff and Table/Room QR guests. After a pre-bill it changes a total the guest saw, so it needs
 * a manager like any discount (`approval_required`).
 */
class ApplyPosPromoCode
{
    public function __construct(
        private PosPromotionEvaluator $evaluator,
        private RecalculatePosOrder $recalculate,
        private BumpCfdVersion $bumpCfdVersion,
    ) {}

    public function __invoke(Property $property, PosOrder $order, ?string $code, ?User $actor = null, ?User $approver = null): PosActionResult
    {
        $registerId = null;

        $result = DB::transaction(function () use ($property, $order, $code, $actor, $approver, &$registerId): PosActionResult {
            $locked = PosOrder::query()
                ->where('property_id', $property->id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->with(['outlet.property.settings', 'shift'])
                ->first();

            if ($locked === null) {
                return PosActionResult::refused('order_invalid');
            }

            if ($locked->status !== PosOrderStatus::Open) {
                return PosActionResult::refused('order_not_open');
            }

            if ($locked->prebill_print_count >= 1 && $approver === null) {
                return PosActionResult::refused('approval_required');
            }

            $cleanCode = $code === null ? null : strtoupper(trim($code));

            if ($cleanCode === null || $cleanCode === '') {
                $locked->forceFill(['promo_code' => null])->save();
                ($this->recalculate)($locked);
                $registerId = $locked->shift?->pos_register_id;

                return PosActionResult::saved($locked->refresh());
            }

            $promotion = PosPromotion::query()
                ->where('property_id', $property->id)
                ->where('kind', PosPromotionKind::PromoCode->value)
                ->whereRaw('lower(code) = lower(?)', [$cleanCode])
                ->where(function ($query) use ($locked): void {
                    $query->whereNull('pos_outlet_id')->orWhere('pos_outlet_id', $locked->pos_outlet_id);
                })
                ->first();

            if ($promotion === null || ! $promotion->active) {
                return PosActionResult::refused('promo_code_invalid');
            }

            $tz = $locked->outlet->property->settings->time_zone ?: 'Asia/Kuala_Lumpur';

            if (! $this->evaluator->isActiveNow($promotion, CarbonImmutable::now($tz))) {
                return PosActionResult::refused('promo_code_expired');
            }

            if ($promotion->usage_limit !== null && $promotion->usage_count >= $promotion->usage_limit) {
                return PosActionResult::refused('promo_code_limit_reached');
            }

            $lines = $locked->lines()
                ->where('kitchen_status', '!=', PosKitchenStatus::Voided->value)
                ->where('line_kind', '!=', PosOrderLineKind::PackagingFee->value)
                ->with(['modifiers', 'variant.item'])
                ->get();

            if (! $this->evaluator->savingsFor($promotion, $lines)->isPositive()) {
                return PosActionResult::refused('promo_min_spend_not_met');
            }

            $locked->forceFill(['promo_code' => $promotion->code])->save();
            $priced = ($this->recalculate)($locked);

            if ($priced->isRefused()) {
                return PosActionResult::refused((string) $priced->refusal);
            }

            $registerId = $locked->shift?->pos_register_id;

            $log = activity()->performedOn($locked)->event('pos.promo_code_applied')
                ->withProperties(['property_id' => $property->id, 'code' => $promotion->code, 'promotion_id' => $promotion->id]);

            if ($actor !== null) {
                $log->causedBy($actor);
            }

            $log->log('POS promo code applied');

            return PosActionResult::saved($locked->refresh());
        });

        if (! $result->isRefused() && $registerId !== null) {
            ($this->bumpCfdVersion)($registerId);
        }

        return $result;
    }
}
