<?php

namespace App\Services\FrontDesk;

use App\Actions\Reservations\AssignmentResult;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Bed;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Services\Availability\FreeUnits;
use App\Services\NightAudit\CurrentBusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether two units can swap rooms or beds. Each unit swaps its nights from the business date (or its arrival, when
 * later) to its departure, so the dates need not match: the swap works as long as no third stay, room block or day use
 * takes a night in the other's room. It reads only. See docs/18-front-desk/02-room-and-bed-assignment.md#swap-rooms.
 */
class UnitSwapRule
{
    public function __construct(
        private FreeUnits $freeUnits,
        private CurrentBusinessDate $currentBusinessDate,
    ) {}

    public function plan(ReservationUnit $first, ReservationUnit $second): UnitSwapPlan
    {
        if ($first->id === $second->id || $first->property_id !== $second->property_id) {
            return UnitSwapPlan::refused(AssignmentResult::REFUSAL_SWAP_UNIT_NOT_FOUND);
        }

        $businessDate = $this->businessDate($first);
        $sides = [];

        foreach ([$first, $second] as $unit) {
            $refusal = match (true) {
                ! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true) => AssignmentResult::REFUSAL_UNIT_NOT_OPEN,
                $unit->stay_type === StayType::DayUse => AssignmentResult::REFUSAL_DAY_USE_UNIT,
                $unit->whole_room_id !== null => AssignmentResult::REFUSAL_SWAP_WHOLE_DORM,
                default => null,
            };

            if ($refusal !== null) {
                return UnitSwapPlan::refused($refusal);
            }

            $from = $this->firstNight($unit, $businessDate);

            if ($from->gte($unit->departure_date->startOfDay())) {
                return UnitSwapPlan::refused(AssignmentResult::REFUSAL_NIGHT_IN_PAST);
            }

            $place = $this->onlyPlace($unit->nights()->whereDate('date', '>=', $from->toDateString())->with(['room', 'bed.room'])->get());

            if ($place === null) {
                return UnitSwapPlan::refused(AssignmentResult::REFUSAL_SWAP_NO_ROOM);
            }

            $room = $place instanceof Bed ? $place->room : $place;
            $sides[] = ['place' => $place, 'label' => $this->label($place), 'roomTypeId' => $room->room_type_id, 'from' => $from];
        }

        if ($sides[0]['place']->is($sides[1]['place'])) {
            return UnitSwapPlan::refused(AssignmentResult::REFUSAL_UNCHANGED);
        }

        foreach ([[$first, 0, 1], [$second, 1, 0]] as [$unit, $own, $other]) {
            $refusal = $this->moveRefusal($unit, $sides[$own]['from'], $sides[$other], [$first->id, $second->id]);

            if ($refusal !== null) {
                return $refusal;
            }
        }

        return UnitSwapPlan::ready($sides);
    }

    /**
     * The units `$unit` may swap with: open overnight stays that share a night with the rest of its stay, have one room
     * or bed, and whose nights and its own have no other booking in the way. Room blocks and day use are left to
     * `plan()`, which runs when one is picked. The same dates come first, then the same room type, then the room order.
     *
     * @return Collection<int, array{unit: ReservationUnit, label: string, sameDates: bool}>
     */
    public function candidates(ReservationUnit $unit): Collection
    {
        $businessDate = $this->businessDate($unit);
        $from = $this->firstNight($unit, $businessDate);
        $place = $this->onlyPlace($unit->nights()->whereDate('date', '>=', $from->toDateString())->with(['room', 'bed.room'])->get());

        if ($place === null) {
            return collect();
        }

        $sellUnit = $unit->roomType()->firstOrFail()->sell_unit;
        $column = $sellUnit === SellUnit::Bed ? 'bed_id' : 'room_id';
        $others = ReservationUnit::query()
            ->where('property_id', $unit->property_id)
            ->where('id', '!=', $unit->id)
            ->where('stay_type', StayType::Overnight->value)
            ->whereNull('whole_room_id')
            ->whereIn('status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value])
            ->whereDate('arrival_date', '<', $unit->departure_date)
            ->whereDate('departure_date', '>', $from)
            ->whereHas('roomType', fn ($types) => $types->where('sell_unit', $sellUnit->value))
            ->with([
                'nights' => fn ($nights) => $nights->when($businessDate !== null, fn ($query) => $query->whereDate('date', '>=', $businessDate)),
                'nights.room', 'nights.bed.room', 'roomType', 'ratePlan.roomTypes:id',
                'reservation.booker', 'guests' => fn ($guests) => $guests->where('is_primary', true), 'guests.guest',
            ])
            ->get();
        $ownTypes = $unit->ratePlan()->firstOrFail()->roomTypes()->pluck('room_types.id');
        $ownNights = $this->dates($unit, $from);
        $taken = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $unit->property_id)
            ->whereDate('unit_nights.date', '>=', $from)
            ->whereDate('unit_nights.date', '<', collect([$unit, ...$others])->max('departure_date'))
            ->whereNotNull('unit_nights.'.$column)
            ->get(['unit_nights.reservation_unit_id', 'unit_nights.'.$column, 'unit_nights.date'])
            ->groupBy($column)
            ->map(fn ($nights) => $nights->mapWithKeys(fn (UnitNight $night): array => [$night->date->toDateString() => $night->reservation_unit_id]));
        $isBlocked = fn (int $placeId, array $dates, array $unitIds): bool => array_any(
            $dates,
            fn (string $date): bool => isset($taken[$placeId][$date]) && ! in_array($taken[$placeId][$date], $unitIds, true),
        );

        return $others
            ->map(fn (ReservationUnit $other): array => ['unit' => $other, 'place' => $this->onlyPlace($other->nights)])
            ->filter(function (array $item) use ($unit, $place, $from, $ownTypes, $ownNights, $isBlocked, $businessDate): bool {
                $other = $item['unit'];

                if ($item['place'] === null || $item['place']->is($place)) {
                    return false;
                }

                $otherFrom = $this->firstNight($other, $businessDate);
                $sameType = $other->room_type_id === $unit->room_type_id
                    || ($from->equalTo($unit->arrival_date->startOfDay())
                        && $otherFrom->equalTo($other->arrival_date->startOfDay())
                        && $ownTypes->contains($other->room_type_id)
                        && $other->ratePlan->roomTypes->contains('id', $unit->room_type_id));

                return $sameType
                    && ! $isBlocked($item['place']->id, $ownNights, [$unit->id, $other->id])
                    && ! $isBlocked($place->id, $this->dates($other, $otherFrom), [$unit->id, $other->id]);
            })
            ->map(fn (array $item): array => [
                'unit' => $item['unit'],
                'label' => $this->label($item['place']),
                'sameDates' => $item['unit']->arrival_date->equalTo($unit->arrival_date) && $item['unit']->departure_date->equalTo($unit->departure_date),
            ])
            ->sort(fn (array $a, array $b): int => $b['sameDates'] <=> $a['sameDates']
                ?: ($b['unit']->room_type_id === $unit->room_type_id) <=> ($a['unit']->room_type_id === $unit->room_type_id)
                ?: strnatcmp($a['label'], $b['label']))
            ->values();
    }

    /**
     * "101" for a room, "D1 · Bed 2" for a bed.
     */
    public function label(Room|Bed $place): string
    {
        return $place instanceof Bed ? $place->room->number.' · '.$place->label : $place->number;
    }

    /**
     * The room or bed of the unit for the rest of its stay, or null when a night has none or it changes.
     */
    public function currentPlace(ReservationUnit $unit): Room|Bed|null
    {
        return $this->onlyPlace($unit->nights()->whereDate('date', '>=', $this->firstNight($unit, $this->businessDate($unit))->toDateString())->with(['room', 'bed.room'])->get());
    }

    /**
     * Why the unit cannot take the other's room or bed. The room type follows the rules of `MoveUnit`: another type must
     * be sold on the unit's rate plan with the same sell unit, and the whole stay moves.
     *
     * @param  array{place: Room|Bed, label: string, roomTypeId: int, from: CarbonImmutable}  $target
     * @param  list<int>  $unitIds
     */
    private function moveRefusal(ReservationUnit $unit, CarbonImmutable $from, array $target, array $unitIds): ?UnitSwapPlan
    {
        $type = RoomType::query()->findOrFail($target['roomTypeId']);
        $isBed = $target['place'] instanceof Bed;

        if ($type->id !== $unit->room_type_id) {
            if ($type->sell_unit !== $unit->roomType()->firstOrFail()->sell_unit || ! $unit->ratePlan()->firstOrFail()->roomTypes()->whereKey($type->id)->exists()) {
                return UnitSwapPlan::refused(AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED);
            }

            if (! $from->equalTo($unit->arrival_date->startOfDay())) {
                return UnitSwapPlan::refused(AssignmentResult::REFUSAL_WHOLE_STAY_REQUIRED);
            }
        }

        if (! $this->freeUnits->isSellable($type, $target['place']->id)) {
            return UnitSwapPlan::refused($isBed ? AssignmentResult::REFUSAL_BED_NOT_FOUND : AssignmentResult::REFUSAL_ROOM_NOT_FOUND);
        }

        $taken = $this->freeUnits->firstTakenNight($type, $target['place']->id, $from, $unit->departure_date, $unitIds, $unit->arrival_time, $unit->departure_time);

        return $taken === null ? null : UnitSwapPlan::refused(AssignmentResult::REFUSAL_SWAP_ROOM_TAKEN, $taken, $target['label']);
    }

    private function firstNight(ReservationUnit $unit, ?CarbonImmutable $businessDate): CarbonImmutable
    {
        $arrival = $unit->arrival_date->toImmutable()->startOfDay();

        return $businessDate !== null && $businessDate->gt($arrival) ? $businessDate : $arrival;
    }

    private function businessDate(ReservationUnit $unit): ?CarbonImmutable
    {
        return $this->currentBusinessDate->date($unit->property)?->startOfDay();
    }

    /**
     * @return list<string>
     */
    private function dates(ReservationUnit $unit, CarbonImmutable $from): array
    {
        $dates = [];

        for ($date = $from; $date->lt($unit->departure_date->startOfDay()); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    /**
     * @param  Collection<int, UnitNight>  $nights
     */
    private function onlyPlace(Collection $nights): Room|Bed|null
    {
        $keys = $nights->map(fn (UnitNight $night): string => $night->bed_id.'/'.$night->room_id)->unique();

        return $keys->count() === 1 ? ($nights->first()->bed ?? $nights->first()->room) : null;
    }
}
