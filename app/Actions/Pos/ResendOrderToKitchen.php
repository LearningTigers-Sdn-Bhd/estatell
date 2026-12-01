<?php

namespace App\Actions\Pos;

use App\Enums\PosKitchenStatus;
use App\Enums\PosOrderLineKind;
use App\Models\PosKitchenStation;
use App\Models\PosOrder;
use App\Models\Property;
use App\Models\User;
use App\Services\Pos\KitchenDisplay;
use Illuminate\Support\Facades\DB;

/**
 * Resend already-fired lines of an on-screen order to their kitchen stations without deducting stock or recipe ingredients
 * again. Any fired line missing a station (or pointing to another outlet's station) is routed using the outlet's current
 * kitchen routing, and every affected station's KDS/ODS screen version is bumped immediately. A refusal writes nothing.
 * See docs/34-native-pos/06-kitchen-kds-and-qr.md.
 */
class ResendOrderToKitchen
{
    public function __construct(
        private KitchenDisplay $kitchenDisplay,
        private BumpKitchenVersion $bumpKitchenVersion,
    ) {}

    public function __invoke(User $actor, Property $property, PosOrder $order): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $order): PosActionResult {
            $order = PosOrder::query()->where('property_id', $property->id)->whereKey($order->id)->lockForUpdate()->first();

            if ($order === null) {
                return PosActionResult::refused('order_invalid');
            }

            if (! $this->kitchenDisplay->isOnScreen($order)) {
                return PosActionResult::refused('order_not_open');
            }

            $lines = $order->lines()
                ->whereIn('kitchen_status', [PosKitchenStatus::Fired->value, PosKitchenStatus::Preparing->value, PosKitchenStatus::Ready->value])
                ->where('line_kind', '!=', PosOrderLineKind::PackagingFee->value)
                ->with(['order', 'variant.item', 'kitchenStation'])
                ->lockForUpdate()
                ->get();

            if ($lines->isEmpty()) {
                return PosActionResult::refused('nothing_to_resend');
            }

            $stationIds = [];
            $rerouted = 0;

            foreach ($lines as $line) {
                $currentStation = $line->kitchenStation;
                $needsRoute = $currentStation === null || $currentStation->pos_outlet_id !== $order->pos_outlet_id;
                $stationId = $needsRoute ? $this->kitchenDisplay->stationIdFor($line) : $line->kitchen_station_id;

                if ($needsRoute && $stationId !== $line->kitchen_station_id) {
                    $line->forceFill(['kitchen_station_id' => $stationId])->save();
                    $rerouted++;
                }

                if ($stationId !== null) {
                    $stationIds[$stationId] = true;
                }
            }

            foreach (array_keys($stationIds) as $stationId) {
                ($this->bumpKitchenVersion)(PosKitchenStation::query()->find($stationId));
            }

            activity()->performedOn($order)->causedBy($actor)->event('pos.kitchen_resent')
                ->withProperties([
                    'property_id' => $property->id,
                    'pos_order_line_ids' => $lines->pluck('id')->all(),
                    'rerouted_count' => $rerouted,
                    'station_ids' => array_keys($stationIds),
                ])
                ->log('POS lines resent to kitchen');

            return PosActionResult::saved($order->refresh());
        });
    }
}
