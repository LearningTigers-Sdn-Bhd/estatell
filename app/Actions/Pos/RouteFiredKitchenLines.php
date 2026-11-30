<?php

namespace App\Actions\Pos;

use App\Enums\PosKitchenStatus;
use App\Enums\PosOrderLineKind;
use App\Models\PosKitchenStation;
use App\Models\PosOrderLine;
use App\Models\PosOutlet;
use App\Services\Pos\KitchenDisplay;

/**
 * Route unserved lines on live kitchen tickets that have no station or were assigned to another outlet's station.
 * Keep the kitchen status and timestamps so rerouting never fires the line again. Run after kitchen routing is saved.
 */
class RouteFiredKitchenLines
{
    public function __construct(private KitchenDisplay $kitchenDisplay, private BumpKitchenVersion $bumpKitchenVersion) {}

    public function __invoke(PosOutlet $outlet): int
    {
        $lines = PosOrderLine::query()
            ->where('property_id', $outlet->property_id)
            ->whereHas('order', fn ($orders) => $this->kitchenDisplay->onScreen($orders->where('pos_outlet_id', $outlet->id), $outlet->property_id))
            ->whereIn('kitchen_status', [PosKitchenStatus::Fired->value, PosKitchenStatus::Preparing->value, PosKitchenStatus::Ready->value])
            ->where('line_kind', '!=', PosOrderLineKind::PackagingFee->value)
            ->whereDoesntHave('kitchenStation', fn ($stations) => $stations->where('pos_outlet_id', $outlet->id))
            ->with(['order', 'variant.item'])
            ->lockForUpdate()
            ->get();

        $routed = 0;
        $stationIds = [];

        foreach ($lines as $line) {
            $stationId = $this->kitchenDisplay->stationIdFor($line);

            if ($stationId === $line->kitchen_station_id) {
                continue;
            }

            if ($line->kitchen_station_id !== null) {
                $stationIds[$line->kitchen_station_id] = true;
            }

            $line->forceFill(['kitchen_station_id' => $stationId])->save();

            if ($stationId !== null) {
                $stationIds[$stationId] = true;
                $routed++;
            }
        }

        foreach (array_keys($stationIds) as $stationId) {
            ($this->bumpKitchenVersion)(PosKitchenStation::query()->find($stationId));
        }

        return $routed;
    }
}
