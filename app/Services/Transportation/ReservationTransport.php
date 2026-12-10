<?php

namespace App\Services\Transportation;

use App\Actions\Transportation\SetTransportLegs;
use App\Actions\Transportation\TransportLegResult;
use App\Data\Transfers\TransferRouteData;
use App\Data\Transportation\TransportLegRowData;
use App\Enums\PermissionEnum;
use App\Enums\TransportChargeType;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\TransportRoute;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The reservation page Transport tab: a row per unit, mode and direction in travel order (in by road then boat, out by
 * boat then road), and one row per part of a transfer in parts, only for the modes the property uses, and the routes for the leg Dialog. A cancelled or no-show unit
 * shows only the legs it kept; a day use unit shows no boat rows. See docs/24-transportation/06-legs.md#transport-tab.
 */
class ReservationTransport
{
    public function __construct(private TransportLegAccess $access, private DepartureValues $departureValues) {}

    /**
     * @param  Collection<int, ReservationUnit>  $units
     * @param  array<int, string>  $labels  Unit label by unit id
     * @return array{legRows: list<TransportLegRowData>, transportRoutes: list<TransferRouteData>, chargeTypes: array<string, list<array{value: string, label: string}>>}
     */
    public function tabProps(User $user, Property $property, Collection $units, array $labels): array
    {
        $canManage = $user->can(PermissionEnum::ReservationsManage->value);
        $modes = array_values(array_filter(TransportMode::cases(), fn (TransportMode $mode): bool => Transportation::allows($property, $mode)));

        $legs = UnitTransportLeg::query()
            ->where('property_id', $property->id)
            ->whereIn('reservation_unit_id', $units->modelKeys())
            ->with(['transportRoute', 'boatDeparture.route', 'boatDeparture.defaultBoat', 'boatDeparture.route.defaultVehicle', 'transportRun.vehicle', 'transportRun.crew'])
            ->orderBy('part')
            ->get();

        $prices = $this->prices($legs);
        $legs = $legs->groupBy(fn (UnitTransportLeg $leg): string => $leg->reservation_unit_id.'-'.$leg->mode->value.'-'.$leg->direction->value);
        $rows = [];

        foreach ($units as $unit) {
            if (! isset($labels[$unit->id])) {
                continue;
            }

            foreach (SetTransportLegs::travelOrder() as [$mode, $direction]) {
                $parts = $legs->get($unit->id.'-'.$mode->value.'-'.$direction->value, collect())->values();
                $refusal = $this->access->refusalFor($unit, $mode, $direction);
                $closed = in_array($unit->status, [UnitStatus::Cancelled, UnitStatus::NoShow], true);

                if ($parts->isEmpty() && (! in_array($mode, $modes, true) || $closed || $refusal === TransportLegResult::REFUSAL_DAY_USE)) {
                    continue;
                }

                $canEdit = $canManage && in_array($mode, $modes, true) && $refusal === null;

                foreach ($parts->isEmpty() ? [null] : $parts->all() as $leg) {
                    $rows[] = TransportLegRowData::fromLeg(
                        $unit,
                        $labels[$unit->id],
                        $mode,
                        $direction,
                        $leg,
                        $leg === null ? null : ($prices[$leg->id] ?? null),
                        $canEdit,
                        $leg?->boatDeparture === null ? null : $this->departureValues->defaultVehicle($leg->boatDeparture)?->name,
                        max(1, $parts->count()),
                    );
                }
            }
        }

        return [
            'legRows' => $rows,
            'transportRoutes' => $canManage ? $this->routes($property, $modes) : [],
            'chargeTypes' => collect($modes)->mapWithKeys(fn (TransportMode $mode): array => [$mode->value => TransportChargeType::options($mode)])->all(),
        ];
    }

    /**
     * The available routes of the property with their prices, by name, for the leg Dialog and the booking form (road only
     * by default).
     *
     * @param  list<TransportMode>  $modes
     * @return list<TransferRouteData>
     */
    public function routes(Property $property, array $modes = [TransportMode::Road]): array
    {
        if ($modes === []) {
            return [];
        }

        return array_values(TransportRoute::query()
            ->where('property_id', $property->id)
            ->whereIn('mode', array_map(fn (TransportMode $mode): string => $mode->value, $modes))
            ->where('active', true)
            ->with(['perPersonChargeItem', 'privateChargeItem'])
            ->orderBy('name')
            ->get()
            ->map(fn (TransportRoute $route): TransferRouteData => TransferRouteData::fromModel($route))
            ->all());
    }

    /**
     * The fare each leg adds, as "Speedboat · 50.00", by leg id. A leg with no fare is left out.
     *
     * @param  Collection<int, UnitTransportLeg>  $legs
     * @return array<int, string>
     */
    private function prices(Collection $legs): array
    {
        $itemIds = $legs->mapWithKeys(fn (UnitTransportLeg $leg): array => [$leg->id => $leg->mode->strategy()->chargeItemId($leg)])->filter();
        $items = ChargeItem::query()->whereKey($itemIds->unique()->values()->all())->get()->keyBy('id');

        return $itemIds
            ->map(fn (int $itemId): ?string => $items->has($itemId) ? $items[$itemId]->name.' · '.$items[$itemId]->default_amount : null)
            ->filter()
            ->all();
    }
}
