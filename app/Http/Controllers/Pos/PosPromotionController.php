<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\SavePosPromotion;
use App\Data\Property\CurrencyData;
use App\Enums\PosPromotionKind;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pos\Concerns\RespondsToPos;
use App\Http\Requests\Pos\SavePosPromotionRequest;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\PosOutlet;
use App\Models\PosPromotion;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages automated POS promotions (Happy Hour, BOGO/Bundles, Spend Thresholds, and Promo Codes).
 */
class PosPromotionController extends Controller
{
    use RespondsToPos;

    public function index(Property $property): Response
    {
        $property->loadMissing('settings');

        return Inertia::render('settings/pos/promotions', [
            'currency' => CurrencyData::forProperty($property),
            'kinds' => PosPromotionKind::options(),
            'outlets' => PosOutlet::query()->where('property_id', $property->id)->where('pos_enabled', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (PosOutlet $outlet): array => ['value' => (string) $outlet->id, 'label' => $outlet->name])->values()->all(),
            'categories' => PosCategory::query()->where('property_id', $property->id)->where('active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (PosCategory $category): array => ['value' => (string) $category->id, 'label' => $category->name])->values()->all(),
            'items' => PosItem::query()->where('property_id', $property->id)->where('active', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn (PosItem $item): array => ['value' => (string) $item->id, 'label' => $item->name])->values()->all(),
            'promotions' => PosPromotion::query()
                ->where('property_id', $property->id)
                ->with('outlet:id,name')
                ->orderByDesc('active')
                ->orderBy('priority')
                ->orderByDesc('id')
                ->get()
                ->map(fn (PosPromotion $promo): array => [
                    'id' => $promo->id,
                    'outletId' => $promo->pos_outlet_id,
                    'outletName' => $promo->outlet instanceof PosOutlet ? $promo->outlet->name : 'All outlets',
                    'name' => $promo->name,
                    'kind' => $promo->kind->value,
                    'kindLabel' => $promo->kind->label(),
                    'kindTone' => $promo->kind->tone(),
                    'code' => $promo->code,
                    'discountType' => $promo->discount_type,
                    'discountValue' => (string) $promo->discount_value,
                    'minSpend' => $promo->min_spend === null ? null : (string) $promo->min_spend,
                    'buyQuantity' => $promo->buy_quantity,
                    'getQuantity' => $promo->get_quantity,
                    'targetType' => $promo->target_type,
                    'targetIds' => $promo->target_ids ?? [],
                    'daysOfWeek' => $promo->days_of_week ?? [],
                    'startTime' => $promo->start_time === null ? null : substr($promo->start_time, 0, 5),
                    'endTime' => $promo->end_time === null ? null : substr($promo->end_time, 0, 5),
                    'startsAt' => $promo->starts_at?->toDateString(),
                    'endsAt' => $promo->ends_at?->toDateString(),
                    'usageLimit' => $promo->usage_limit,
                    'usageCount' => $promo->usage_count,
                    'priority' => $promo->priority,
                    'active' => $promo->active,
                ])->values()->all(),
        ]);
    }

    public function store(SavePosPromotionRequest $request, Property $property, SavePosPromotion $savePosPromotion): RedirectResponse
    {
        $this->toast($savePosPromotion($request->user(), $property, $request->validated())->refusal, __('Promotion created.'));

        return back();
    }

    public function update(SavePosPromotionRequest $request, Property $property, int $promotion, SavePosPromotion $savePosPromotion): RedirectResponse
    {
        $model = PosPromotion::query()->where('property_id', $property->id)->findOrFail($promotion);
        $this->toast($savePosPromotion($request->user(), $property, $request->validated(), $model)->refusal, __('Promotion saved.'));

        return back();
    }
}
