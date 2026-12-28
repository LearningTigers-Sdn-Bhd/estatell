<?php

namespace App\Services\Packages;

use App\Models\RatePlan;
use Illuminate\Support\Collection;

/**
 * The prices a package keeps for a room type it does not sell now. They are hidden from the Pricing rules tab and come
 * back when the room type is added again. See docs/09-packages/02-package-prices.md#removed-room-types.
 */
class PackageKeptPrices
{
    /**
     * The room types whose prices the Pricing rules tab shows: the active ones the package sells. A day package shows
     * only its tour prices, which have no room type (null).
     *
     * @return list<int|null>
     */
    public function shownRoomTypeIds(RatePlan $ratePlan): array
    {
        return $ratePlan->fixed_nights === 0
            ? [null]
            : array_values($ratePlan->roomTypes()->active()->pluck('room_types.id')->all());
    }

    /**
     * What to tell staff after a plan's room types are saved, naming the room types whose prices are kept or are back.
     *
     * @param  list<int>  $before  The active room types the plan sold before the save.
     * @param  list<int>  $after  The room types it sells now.
     */
    public function savedMessage(RatePlan $ratePlan, array $before, array $after): string
    {
        $removed = $this->pricedNames($ratePlan, array_values(array_diff($before, $after)));
        $added = $this->pricedNames($ratePlan, array_values(array_diff($after, $before)));

        return collect([
            __('Room types saved.'),
            $removed->isEmpty() ? null : trans_choice('The prices of :names are kept and come back if you add it again.|The prices of :names are kept and come back if you add them again.', $removed->count(), ['names' => $this->list($removed)]),
            $added->isEmpty() ? null : __('The earlier prices of :names are back. Check them in Pricing rules.', ['names' => $this->list($added)]),
        ])->filter()->join(' ');
    }

    /**
     * @param  list<int>  $roomTypeIds
     * @return Collection<int, string>
     */
    private function pricedNames(RatePlan $ratePlan, array $roomTypeIds): Collection
    {
        return $roomTypeIds === []
            ? collect()
            : $ratePlan->property->roomTypes()
                ->whereKey($roomTypeIds)
                ->whereIn('id', $ratePlan->packagePrices()->reorder()->select('room_type_id'))
                ->ordered()
                ->pluck('name');
    }

    /**
     * @param  Collection<int, string>  $names
     */
    private function list(Collection $names): string
    {
        return $names->join(', ', ' '.__('and').' ');
    }
}
