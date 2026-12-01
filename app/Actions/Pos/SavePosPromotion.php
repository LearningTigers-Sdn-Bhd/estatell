<?php

namespace App\Actions\Pos;

use App\Enums\PosPromotionKind;
use App\Models\PosOutlet;
use App\Models\PosPromotion;
use App\Models\Property;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates an automated POS promotion rule (Happy Hour, BOGO/Bundle, Spend Threshold, or Promo Code).
 */
class SavePosPromotion
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(User $actor, Property $property, array $data, ?PosPromotion $promotion = null): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $data, $promotion): PosActionResult {
            if ($promotion !== null && $promotion->property_id !== $property->id) {
                return PosActionResult::refused('promotion_invalid');
            }

            $outletId = isset($data['pos_outlet_id']) && $data['pos_outlet_id'] !== ''
                ? (int) $data['pos_outlet_id']
                : null;

            if ($outletId !== null && ! PosOutlet::query()->where('property_id', $property->id)->whereKey($outletId)->exists()) {
                return PosActionResult::refused('outlet_invalid');
            }

            $kind = $data['kind'] instanceof PosPromotionKind
                ? $data['kind']
                : PosPromotionKind::from((string) $data['kind']);

            $code = isset($data['code']) && trim((string) $data['code']) !== ''
                ? strtoupper(trim((string) $data['code']))
                : null;

            if ($kind === PosPromotionKind::PromoCode && $code === null) {
                return PosActionResult::refused('promo_code_required');
            }

            if ($kind !== PosPromotionKind::PromoCode) {
                $code = null;
            }

            if ($code !== null) {
                $duplicate = PosPromotion::query()
                    ->where('property_id', $property->id)
                    ->whereRaw('lower(code) = lower(?)', [$code])
                    ->when($promotion !== null, fn ($query) => $query->whereKeyNot($promotion->id))
                    ->exists();

                if ($duplicate) {
                    return PosActionResult::refused('promo_code_taken');
                }
            }

            $discountType = (string) ($data['discount_type'] ?? 'percent');
            $discountValue = BigDecimal::of((string) ($data['discount_value'] ?? '0'));

            if (! $discountValue->isPositive() || ($discountType === 'percent' && $discountValue->isGreaterThan(100))) {
                return PosActionResult::refused('discount_invalid');
            }

            $model = $promotion ?? new PosPromotion;
            $model->property_id = $property->id;
            $model->fill([
                'pos_outlet_id' => $outletId,
                'name' => trim((string) $data['name']),
                'kind' => $kind,
                'code' => $code,
                'discount_type' => $kind === PosPromotionKind::Bogo ? 'percent' : $discountType,
                'discount_value' => $discountValue->toScale(2)->__toString(),
                'min_spend' => isset($data['min_spend']) && $data['min_spend'] !== '' ? BigDecimal::of((string) $data['min_spend'])->toScale(2)->__toString() : null,
                'buy_quantity' => $kind === PosPromotionKind::Bogo ? max(1, (int) ($data['buy_quantity'] ?? 1)) : null,
                'get_quantity' => $kind === PosPromotionKind::Bogo ? max(1, (int) ($data['get_quantity'] ?? 1)) : null,
                'target_type' => (string) ($data['target_type'] ?? 'all'),
                'target_ids' => isset($data['target_ids']) && is_array($data['target_ids']) && $data['target_ids'] !== []
                    ? array_values(array_unique(array_map(intval(...), $data['target_ids'])))
                    : null,
                'days_of_week' => isset($data['days_of_week']) && is_array($data['days_of_week']) && $data['days_of_week'] !== []
                    ? array_values(array_unique(array_map(intval(...), $data['days_of_week'])))
                    : null,
                'start_time' => isset($data['start_time']) && trim((string) $data['start_time']) !== '' ? trim((string) $data['start_time']) : null,
                'end_time' => isset($data['end_time']) && trim((string) $data['end_time']) !== '' ? trim((string) $data['end_time']) : null,
                'starts_at' => isset($data['starts_at']) && trim((string) $data['starts_at']) !== '' ? CarbonImmutable::parse(trim((string) $data['starts_at'])) : null,
                'ends_at' => isset($data['ends_at']) && trim((string) $data['ends_at']) !== '' ? CarbonImmutable::parse(trim((string) $data['ends_at'])) : null,
                'usage_limit' => isset($data['usage_limit']) && $data['usage_limit'] !== '' ? (int) $data['usage_limit'] : null,
                'priority' => (int) ($data['priority'] ?? 10),
                'active' => (bool) ($data['active'] ?? true),
            ])->save();

            activity()->performedOn($model)->causedBy($actor)
                ->event($promotion === null ? 'pos.promotion_created' : 'pos.promotion_updated')
                ->withProperties(['property_id' => $property->id, 'kind' => $kind->value, 'code' => $code])
                ->log('POS promotion saved');

            return PosActionResult::saved($model);
        });
    }
}
