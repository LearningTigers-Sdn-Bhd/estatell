<?php

namespace App\Services\ExtraBeds;

use App\Data\ExtraBeds\ExtraBedGuestData;
use App\Data\ExtraBeds\ExtraBedOptionData;
use App\Data\ExtraBeds\ExtraBedUnitData;
use App\Data\ExtraBeds\ReservationExtraBedsData;
use App\Data\ExtraBeds\UnitExtraBedData;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Features\ExtraBeds;
use App\Models\ExtraBed;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;
use App\Models\UnitGuest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Pennant\Feature;

/**
 * The Extra beds section of a reservation: its assigned beds, and what the Add extra bed Sheet needs. Null hides the
 * section: the feature is off and no bed is assigned. While the feature is off, assigned beds show read only.
 */
class ReservationExtraBeds
{
    public function __construct(
        private ExtraBedAvailability $availability,
        private ExtraBedToday $extraBedToday,
    ) {}

    /**
     * @param  Collection<int, ReservationUnit>  $units
     * @param  array<int, string>  $labels  Unit label by unit id.
     */
    public function for(Property $property, Collection $units, array $labels, bool $canViewGuest): ?ReservationExtraBedsData
    {
        $isOn = Feature::for($property)->active(ExtraBeds::class);
        $beds = UnitExtraBed::query()
            ->whereIn('reservation_unit_id', $units->modelKeys())
            ->with(['extraBed', 'unitGuest.guest'])
            ->orderBy('reservation_unit_id')
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        if (! $isOn && $beds->isEmpty()) {
            return null;
        }

        $today = $this->extraBedToday->date($property);
        $open = $isOn
            ? $units->filter(fn (ReservationUnit $unit): bool => in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true))
            : $units->take(0);
        $rooms = $open->filter(fn (ReservationUnit $unit): bool => $unit->stay_type !== StayType::DayUse
            && $unit->roomType->sell_unit === SellUnit::Room
            && $unit->departure_date->toDateString() > $today->toDateString())->values();
        $rooms->loadMissing('guests.guest');

        return new ReservationExtraBedsData(
            beds: array_values($beds->map(fn (UnitExtraBed $bed): UnitExtraBedData => UnitExtraBedData::fromModel(
                $bed, $labels[$bed->reservation_unit_id], $canViewGuest, $today->toDateString(), $rooms->contains('id', $bed->reservation_unit_id),
            ))->all()),
            options: $this->options($property, $rooms),
            units: array_values($rooms->map(fn (ReservationUnit $unit): ExtraBedUnitData => new ExtraBedUnitData(
                id: $unit->id,
                label: $labels[$unit->id],
                arrival: $unit->arrival_date->toDateString(),
                departure: $unit->departure_date->toDateString(),
                takesAdult: $unit->adults < $unit->roomType->max_adults,
                takesChild: $unit->children < $unit->roomType->max_children,
                guests: $canViewGuest
                    ? array_values($unit->guests->map(fn (UnitGuest $guest): ExtraBedGuestData => new ExtraBedGuestData($guest->id, $guest->guest->full_name))->all())
                    : [],
            ))->all()),
            today: $today->toDateString(),
        );
    }

    /**
     * @param  Collection<int, ReservationUnit>  $rooms
     * @return list<ExtraBedOptionData>
     */
    private function options(Property $property, Collection $rooms): array
    {
        if ($rooms->isEmpty()) {
            return [];
        }

        $types = $property->extraBeds()->active()->ordered()->with('chargeItem')->get();
        $assigned = $this->availability->assigned(
            array_values(array_map(intval(...), $types->modelKeys())),
            CarbonImmutable::parse((string) $rooms->min(fn (ReservationUnit $unit): string => $unit->arrival_date->toDateString())),
            CarbonImmutable::parse((string) $rooms->max(fn (ReservationUnit $unit): string => $unit->departure_date->toDateString())),
        );

        return array_values($types->map(fn (ExtraBed $type): ExtraBedOptionData => ExtraBedOptionData::fromModel($type, $assigned[$type->id]))->all());
    }
}
