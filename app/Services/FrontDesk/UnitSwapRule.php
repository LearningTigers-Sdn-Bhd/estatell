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
     * The units `$unit` might swap with: open overnight stays of the same sell unit that share a night with the rest of
     * its stay, each with the reason it cannot swap (`refusal`) or null: it has no single room or bed, its room type does
     * not fit, or another booking is in the way (the first such night). Room blocks and day use are left to `plan()`,
     * which runs when one is picked. The ones that can swap come first, then the same dates, the same room type and the
     * room order.
     *
     * @return Collection<int, array{unit: ReservationUnit, label: string, sameDates: bool, refusal: AssignmentResult|null}>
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
        $firstClash = fn (int $placeId, array $dates, array $unitIds): ?string => array_find(
            $dates,
            fn (string $date): bool => isset($taken[$placeId][$date]) && ! in_array($taken[$placeId][$date], $unitIds, true),
        );

        return $others
            ->map(fn (ReservationUnit $other): array => ['unit' => $other, 'place' => $this->onlyPlace($other->nights)])
            ->reject(fn (array $item): bool => $item['place']?->is($place) ?? false)
            ->map(function (array $item) use ($unit, $place, $from, $ownTypes, $ownNights, $firstClash, $businessDate): array {
                $other = $item['unit'];

                return [
                    'unit' => $other,
                    'label' => match (true) {
                        $item['place'] !== null => $this->label($item['place']),
                        $other->nights->contains(fn (UnitNight $night): bool => $night->room_id !== null || $night->bed_id !== null) => __('Several rooms'),
                        default => __('No room yet'),
                    },
                    'sameDates' => $other->arrival_date->equalTo($unit->arrival_date) && $other->departure_date->equalTo($unit->departure_date),
                    'refusal' => $this->candidateRefusal($unit, $other, $place, $item['place'], $from, $this->firstNight($other, $businessDate), $ownTypes, $ownNights, $firstClash),
                ];
            })
            ->sort(fn (array $a, array $b): int => ($a['refusal'] === null ? 0 : 1) <=> ($b['refusal'] === null ? 0 : 1)
                ?: $b['sameDates'] <=> $a['sameDates']
                ?: ($b['unit']->room_type_id === $unit->room_type_id) <=> ($a['unit']->room_type_id === $unit->room_type_id)
                ?: strnatcmp($a['label'], $b['label']))
            ->values();
    }

    /**
     * Why `$other` cannot swap with `$unit`, or null when it can as far as bookings go.
     *
     * @param  Collection<int, int>  $ownTypes  The room types `$unit`'s rate plan sells.
     * @param  list<string>  $ownNights
     * @param  callable(int, list<string>, list<int>): ?string  $firstClash
     */
    private function candidateRefusal(ReservationUnit $unit, ReservationUnit $other, Room|Bed $place, Room|Bed|null $otherPlace, CarbonImmutable $from, CarbonImmutable $otherFrom, Collection $ownTypes, array $ownNights, callable $firstClash): ?AssignmentResult
    {
        if ($otherPlace === null) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_SWAP_NO_ROOM);
        }

        if ($other->room_type_id !== $unit->room_type_id) {
            if (! $from->equalTo($unit->arrival_date->startOfDay()) || ! $otherFrom->equalTo($other->arrival_date->startOfDay())) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_WHOLE_STAY_REQUIRED);
            }

            if (! $ownTypes->contains($other->room_type_id) || ! $other->ratePlan->roomTypes->contains('id', $unit->room_type_id)) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED);
            }
        }

        $unitIds = [$unit->id, $other->id];

        if (($date = $firstClash($otherPlace->id, $ownNights, $unitIds)) !== null) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_SWAP_ROOM_TAKEN, CarbonImmutable::parse($date), $this->label($otherPlace));
        }

        if (($date = $firstClash($place->id, $this->dates($other, $otherFrom), $unitIds)) !== null) {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_SWAP_ROOM_TAKEN, CarbonImmutable::parse($date), $this->label($place));
        }

        return null;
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
