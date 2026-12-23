<?php

namespace App\Actions\Rates;

use App\Events\RatesChanged;
use App\Models\DynamicRateSetting;
use App\Models\Property;
use App\Models\User;
use App\Services\Channels\ChannelAriWindow;
use Illuminate\Support\Facades\DB;

class SaveDynamicRates
{
    /**
     * Save the property's dynamic rates: the switch, the tiers, and the plans and room types. The first save creates
     * the row. Prices of any plan may change, so the channels get every price again. See docs/08-rates/06-dynamic-rates.md.
     *
     * @param  list<array{occupancy_from: int, percent: string}>  $tiers
     * @param  list<int>  $ratePlanIds
     * @param  list<int>  $roomTypeIds
     */
    public function __invoke(User $actor, Property $property, bool $enabled, array $tiers, array $ratePlanIds, array $roomTypeIds): void
    {
        DB::transaction(function () use ($actor, $property, $enabled, $tiers, $ratePlanIds, $roomTypeIds): void {
            // Two first saves at once would both insert the row.
            Property::query()->whereKey($property->id)->lockForUpdate()->first(['id']);

            $settings = $property->dynamicRateSetting()->first() ?? new DynamicRateSetting;
            $wasEnabled = $settings->enabled ?? false;
            $settings->property_id = $property->id;
            $settings->fill(['enabled' => $enabled])->save();
            $settings->tiers()->delete();
            $settings->tiers()->createMany($tiers);
            $settings->ratePlans()->sync($ratePlanIds);
            $settings->roomTypes()->sync($roomTypeIds);

            activity()
                ->performedOn($settings)
                ->causedBy($actor)
                ->event('dynamic_rates.updated')
                ->withProperties(['property_id' => $property->id, 'enabled' => $enabled, 'tiers' => $tiers, 'rate_plan_ids' => $ratePlanIds, 'room_type_ids' => $roomTypeIds])
                ->log('Dynamic rates updated');

            if ($enabled || $wasEnabled) {
                RatesChanged::dispatch($property->id, now()->toDateString(), now()->addDays(ChannelAriWindow::DAYS)->toDateString());
            }
        });

        $property->unsetRelation('dynamicRateSetting');
    }
}
