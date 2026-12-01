<?php

namespace App\Services\Pos;

use App\Enums\PosPromotionKind;
use App\Models\PosOrder;
use App\Models\PosOrderLine;
use App\Models\PosPromotion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pure read-only evaluator for automated POS promotions (Happy Hour, BOGO / Bundle, Spend Threshold, and Promo Codes).
 * Given an open order and its live item lines, returns the single best qualifying promotion and its exact RM discount
 * amount (before service charge and tax) so `RecalculatePosOrder` can apply it cleanly through `PosOrderCalculator`.
 */
class PosPromotionEvaluator
{
    /**
     * @param  Collection<int, PosOrderLine>  $itemLines
     * @return array{promotion: PosPromotion, amount: string}|null
     */
    public function evaluate(PosOrder $order, Collection $itemLines, ?CarbonImmutable $now = null): ?array
    {
        if ($itemLines->isEmpty()) {
            return null;
        }

        $order->loadMissing('outlet.property.settings');
        $itemLines->loadMissing('variant.item');
        $tz = $order->outlet->property->settings->time_zone ?: 'Asia/Kuala_Lumpur';
        $moment = ($now ?? CarbonImmutable::now())->setTimezone($tz);

        $promotions = PosPromotion::query()
            ->where('property_id', $order->property_id)
            ->where('active', true)
            ->where(function ($query) use ($order): void {
                $query->whereNull('pos_outlet_id')->orWhere('pos_outlet_id', $order->pos_outlet_id);
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        if ($promotions->isEmpty()) {
            return null;
        }

        $orderPromoCode = $order->promo_code === null ? null : strtolower(trim($order->promo_code));
        $best = null;
        $bestAmount = BigDecimal::zero();

        foreach ($promotions as $promotion) {
            if (! $this->isActiveNow($promotion, $moment)) {
                continue;
            }

            if ($promotion->usage_limit !== null && $promotion->usage_count >= $promotion->usage_limit) {
                continue;
            }

            if ($promotion->kind === PosPromotionKind::PromoCode) {
                if ($orderPromoCode === null || $promotion->code === null || strtolower(trim($promotion->code)) !== $orderPromoCode) {
                    continue;
                }
            }

            $savings = $this->savingsFor($promotion, $itemLines);

            if (! $savings->isPositive()) {
                continue;
            }

            // Explicit guest/staff promo code wins over passive rules if valid, otherwise highest savings wins.
            $isExplicitCode = $promotion->kind === PosPromotionKind::PromoCode;
            $bestIsExplicitCode = $best !== null && $best->kind === PosPromotionKind::PromoCode;

            if ($isExplicitCode && ! $bestIsExplicitCode) {
                $best = $promotion;
                $bestAmount = $savings;

                continue;
            }

            if (! $bestIsExplicitCode && $savings->isGreaterThan($bestAmount)) {
                $best = $promotion;
                $bestAmount = $savings;
            }
        }

        if ($best === null || ! $bestAmount->isPositive()) {
            return null;
        }

        return [
            'promotion' => $best,
            'amount' => $bestAmount->toScale(2, RoundingMode::HalfUp)->__toString(),
        ];
    }

    public function isActiveNow(PosPromotion $promotion, CarbonImmutable $localNow): bool
    {
        if (! $promotion->active) {
            return false;
        }

        $overnightTail = $promotion->start_time !== null && $promotion->end_time !== null
            && substr($promotion->start_time, 0, 5) > substr($promotion->end_time, 0, 5)
            && $localNow->format('H:i') <= substr($promotion->end_time, 0, 5);
        $startedOn = $overnightTail ? $localNow->subDay() : $localNow;
        $today = $startedOn->toDateString();

        if ($promotion->starts_at !== null && $today < $promotion->starts_at->toDateString()) {
            return false;
        }

        if ($promotion->ends_at !== null && $today > $promotion->ends_at->toDateString()) {
            return false;
        }

        if (is_array($promotion->days_of_week) && $promotion->days_of_week !== []) {
            $days = array_map(intval(...), $promotion->days_of_week);

            if (! in_array($startedOn->dayOfWeekIso, $days, true)) {
                return false;
            }
        }

        if ($promotion->start_time !== null && $promotion->end_time !== null) {
            $current = $localNow->format('H:i:s');
            $start = strlen($promotion->start_time) === 5 ? $promotion->start_time.':00' : $promotion->start_time;
            $end = strlen($promotion->end_time) === 5 ? $promotion->end_time.':00' : $promotion->end_time;

            if ($start <= $end) {
                if ($current < $start || $current > $end) {
                    return false;
                }
            } else {
                // Overnight window (e.g. 22:00 to 02:00)
                if ($current < $start && $current > $end) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, PosOrderLine>  $itemLines
     */
    public function savingsFor(PosPromotion $promotion, Collection $itemLines): BigDecimal
    {
        $eligible = $itemLines->filter(fn (PosOrderLine $line): bool => $this->lineMatches($promotion, $line));

        if ($eligible->isEmpty()) {
            return BigDecimal::zero();
        }

        $eligibleGross = BigDecimal::zero();

        foreach ($eligible as $line) {
            $eligibleGross = $eligibleGross->plus($this->lineGross($line));
        }

        if ($promotion->min_spend !== null && $eligibleGross->isLessThan(BigDecimal::of($promotion->min_spend))) {
            return BigDecimal::zero();
        }

        return match ($promotion->kind) {
            PosPromotionKind::Bogo => $this->bogoSavings($promotion, $eligible),
            PosPromotionKind::HappyHour, PosPromotionKind::SpendThreshold, PosPromotionKind::PromoCode => $this->percentOrFixedSavings($promotion, $eligibleGross),
        };
    }

    private function lineMatches(PosPromotion $promotion, PosOrderLine $line): bool
    {
        if ($line->is_entitlement_covered || $line->parent_combo_line_id !== null) {
            return false;
        }

        if ($promotion->target_type === 'all') {
            return true;
        }

        $item = $line->variant?->item;

        if ($item === null) {
            return false;
        }

        $ids = array_map(intval(...), is_array($promotion->target_ids) ? $promotion->target_ids : []);

        if ($ids === []) {
            return false;
        }

        return match ($promotion->target_type) {
            'category' => in_array($item->pos_category_id, $ids, true),
            'item' => in_array($item->id, $ids, true),
            default => false,
        };
    }

    private function lineGross(PosOrderLine $line): BigDecimal
    {
        $base = BigDecimal::of($line->unit_price)->multipliedBy($line->quantity);

        foreach ($line->modifiers as $modifier) {
            $base = $base->plus(BigDecimal::of($modifier->charged_price)->multipliedBy($modifier->quantity)->multipliedBy($line->quantity));
        }

        return $base->toScale(2, RoundingMode::HalfUp);
    }

    private function percentOrFixedSavings(PosPromotion $promotion, BigDecimal $gross): BigDecimal
    {
        $value = BigDecimal::of($promotion->discount_value);

        if (! $value->isPositive()) {
            return BigDecimal::zero();
        }

        if ($promotion->discount_type === 'percent') {
            $pct = $value->isGreaterThan(100) ? BigDecimal::of('100') : $value;

            return $gross->multipliedBy($pct)->dividedBy(100, 2, RoundingMode::HalfUp);
        }

        return $value->isGreaterThan($gross) ? $gross : $value->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Buy X Get Y at `discount_value`% off (100% = free). Discounts the cheapest eligible unit(s) in each bundle.
     *
     * @param  Collection<int, PosOrderLine>  $eligible
     */
    private function bogoSavings(PosPromotion $promotion, Collection $eligible): BigDecimal
    {
        $buy = max(1, (int) ($promotion->buy_quantity ?? 1));
        $get = max(1, (int) ($promotion->get_quantity ?? 1));
        $bundleSize = $buy + $get;

        $unitPrices = [];

        foreach ($eligible as $line) {
            $qty = (int) floor((float) $line->quantity);

            for ($i = 0; $i < $qty; $i++) {
                $unitPrices[] = BigDecimal::of($line->unit_price);
            }
        }

        if (count($unitPrices) < $bundleSize) {
            return BigDecimal::zero();
        }

        usort($unitPrices, fn (BigDecimal $a, BigDecimal $b): int => $a->compareTo($b));
        $freeUnits = (int) floor(count($unitPrices) / $bundleSize) * $get;
        $pct = BigDecimal::of($promotion->discount_value);
        $pct = $pct->isGreaterThan(100) ? BigDecimal::of('100') : $pct;
        $savings = BigDecimal::zero();

        for ($i = 0; $i < $freeUnits; $i++) {
            $savings = $savings->plus($unitPrices[$i]->multipliedBy($pct)->dividedBy(100, 2, RoundingMode::HalfUp));
        }

        return $savings->toScale(2, RoundingMode::HalfUp);
    }
}
