<?php

namespace App\Services\Availability;

use App\Data\Reservations\FreeUnitData;
use App\Data\Reservations\WholeRoomData;
use App\Enums\HousekeepingStatus;
use App\Enums\SellUnit;
use App\Enums\UnitStatus;
use App\Models\Bed;
use App\Models\PropertySetting;
use App\Models\Room;
use App\Models\RoomStatus;
use App\Models\RoomType;
use App\Models\UnitDayUse;
use App\Models\UnitNight;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Spatie\Period\Boundaries;
use Spatie\Period\Period;
use Spatie\Period\Precision;

/**
 * The rooms or beds of a room type that are free on every night of a stay, for the Room / Bed picker and for the
 * check inside `AssignRoom` and `AssignBed`. A unit is not free on a night when a room block covers it, or when a
 * unit that holds inventory already has it. A live day use also takes its room (see `takenNights()`), until its guest
 * checks out early (`vacated_at`): the room is empty, so any overnight booked from then on arrives after. It reads only
 * and stores nothing.
 *
 * `$arrivalTime` and `$departureTime` (`H:i` or `H:i:s`) are the unit's own times, which decide whether a day use on
 * the arrival or departure date overlaps the stay. Without them the property check-in and check-out times count, as
 * for a new booking or a unit with no times yet. See docs/12-reservations/10-day-use.md.
 *
 * `$includeNotReady` is for a walk-in only. It also lists a free room or bed that is not ready, with a `reason`:
 * "In house" when a checked-in unit still holds it, or "Dirty" when its room is Dirty. See
 * docs/12-reservations/05-booking-form.md#room--bed-column.
 */
class FreeUnits
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * Rooms for a Room room type, beds for a Bed room type, in the order of the property's room list.
     *
     * @param  int|null  $exceptUnitId  A reservation unit whose own assignment does not count, so it can keep or change its pick.
     * @param  bool  $includeNotReady  A walk-in: also list the free rooms or beds that are not ready, with their reason.
     * @return list<FreeUnitData>
     */
    public function forStay(RoomType $roomType, CarbonInterface $arrival, CarbonInterface $departure, ?int $exceptUnitId = null, ?string $arrivalTime = null, ?string $departureTime = null, bool $includeNotReady = false): array
    {
        $stay = $this->stay($arrival, $departure);

        if ($stay === null) {
            return [];
        }

        $unitsByRoom = $this->availability->unitsByRoom($roomType);
        $taken = $this->takenNights($roomType, $unitsByRoom, $stay, $exceptUnitId, $arrivalTime, $departureTime);
        $notReady = $includeNotReady ? $this->notReadyReasons($roomType, $unitsByRoom, $arrival) : [];
        $isBed = $roomType->sell_unit === SellUnit::Bed;
        $rooms = Room::query()->whereIn('id', array_keys($unitsByRoom))->orderBy('position')->orderBy('id')->get();
        $beds = $isBed ? Bed::query()->whereIn('room_id', array_keys($unitsByRoom))->get()->keyBy('id') : collect();
        $free = [];

        foreach ($rooms as $room) {
            foreach ($unitsByRoom[$room->id] as $unitId) {
                $reason = $notReady[$unitId] ?? null;

                if (isset($taken[$unitId]) || ($reason !== null && ! $includeNotReady)) {
                    continue;
                }

                $free[] = new FreeUnitData($unitId, $isBed ? $room->number.' · '.$beds[$unitId]->label : $room->number, $reason);
            }
        }

        return $free;
    }

    /**
     * The dorms of a Bed room type whose every active bed is free on every night of the stay: the dorms that can be
     * booked whole. A dorm with no active bed is left out, and a Room room type has none.
     *
     * @return list<WholeRoomData>
     */
    public function wholeRooms(RoomType $roomType, CarbonInterface $arrival, CarbonInterface $departure): array
    {
        $stay = $this->stay($arrival, $departure);

        if ($stay === null || $roomType->sell_unit !== SellUnit::Bed) {
            return [];
        }

        $unitsByRoom = array_filter($this->availability->unitsByRoom($roomType), fn (array $bedIds): bool => $bedIds !== []);
        $taken = $this->takenNights($roomType, $unitsByRoom, $stay, null, null, null);
        $beds = Bed::query()->whereIn('room_id', array_keys($unitsByRoom))->orderBy('label')->orderBy('id')->get(['id', 'room_id'])->groupBy('room_id');
        $rooms = Room::query()->whereIn('id', array_keys($unitsByRoom))->orderBy('position')->orderBy('id')->get(['id', 'number']);
        $whole = [];

        foreach ($rooms as $room) {
            $bedIds = $unitsByRoom[$room->id];

            if (array_any($bedIds, fn (int $bedId): bool => isset($taken[$bedId]))) {
                continue;
            }

            $ordered = array_values(array_filter(array_map(intval(...), $beds->get($room->id, collect())->pluck('id')->all()), fn (int $id): bool => in_array($id, $bedIds, true)));
            $whole[] = new WholeRoomData($room->id, $room->number, $ordered);
        }

        return $whole;
    }

    /**
     * Whether the room or bed is one of the room type's active units.
     */
    public function isSellable(RoomType $roomType, int $unitId): bool
    {
        return array_any($this->availability->unitsByRoom($roomType), fn (array $ids): bool => in_array($unitId, $ids, true));
    }

    /**
     * The first night of the stay on which the room or bed is not free, or null when it is free on every night.
     *
     * @param  int|list<int>|null  $exceptUnitId  The reservation units whose own assignments do not count: two for a room swap.
     */
    public function firstTakenNight(RoomType $roomType, int $unitId, CarbonInterface $arrival, CarbonInterface $departure, int|array|null $exceptUnitId = null, ?string $arrivalTime = null, ?string $departureTime = null): ?CarbonImmutable
    {
        $stay = $this->stay($arrival, $departure);

        if ($stay === null) {
            return null;
        }

        $dates = $this->takenNights($roomType, $this->availability->unitsByRoom($roomType), $stay, $exceptUnitId, $arrivalTime, $departureTime)[$unitId] ?? [];

        return $dates === [] ? null : CarbonImmutable::parse(min($dates));
    }

    /**
     * For each room or bed of the room type, the first night from which it is free on every night to the departure:
     * `$from` when it is free for all of them, the night after its last taken night otherwise. A room or bed taken on
     * the last night is left out. The Timeline reads this once when a drag starts, so a drop on a later night needs no
     * new request.
     *
     * @param  int|null  $exceptUnitId  A reservation unit whose own assignment does not count.
     * @return array<int, string> The first free night (`Y-m-d`) by room or bed id, in the order of the property's room list.
     */
    public function freeFrom(RoomType $roomType, CarbonInterface $from, CarbonInterface $departure, ?int $exceptUnitId = null, ?string $arrivalTime = null, ?string $departureTime = null): array
    {
        $stay = $this->stay($from, $departure);

        if ($stay === null) {
            return [];
        }

        $unitsByRoom = $this->availability->unitsByRoom($roomType);
        $taken = $this->takenNights($roomType, $unitsByRoom, $stay, $exceptUnitId, $arrivalTime, $departureTime);
        $lastNight = $stay->includedEnd()->format('Y-m-d');
        $rooms = Room::query()->whereIn('id', array_keys($unitsByRoom))->orderBy('position')->orderBy('id')->pluck('id');
        $free = [];

        foreach ($rooms as $roomId) {
            foreach ($unitsByRoom[$roomId] as $unitId) {
                $takenDates = $taken[$unitId] ?? [];
                $lastTaken = $takenDates === [] ? null : max($takenDates);

                if ($lastTaken === null) {
                    $free[$unitId] = $stay->includedStart()->format('Y-m-d');
                } elseif ($lastTaken < $lastNight) {
                    $free[$unitId] = CarbonImmutable::parse($lastTaken)->addDay()->toDateString();
                }
            }
        }

        return $free;
    }

    /**
     * The reason each room or bed is not ready on the arrival date, by room or bed id: "In house" when a checked-in unit
     * held it the night before (a unit leaving today counts until it checks out; a unit staying on already takes the
     * arrival night), otherwise "Dirty" when its room is Dirty. A bed takes Dirty from its room. Two queries, whatever the number of units.
     *
     * @param  array<int, list<int>>  $unitsByRoom
     * @return array<int, string>
     */
    private function notReadyReasons(RoomType $roomType, array $unitsByRoom, CarbonInterface $arrival): array
    {
        $dirtyRoomIds = RoomStatus::query()
            ->where('property_id', $roomType->property_id)
            ->whereIn('room_id', array_keys($unitsByRoom))
            ->where('status', HousekeepingStatus::Dirty->value)
            ->pluck('room_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $inHouse = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $roomType->property_id)
            ->where('reservation_units.room_type_id', $roomType->id)
            ->where('reservation_units.status', UnitStatus::CheckedIn->value)
            ->where('unit_nights.date', $arrival->toImmutable()->subDay()->format('Y-m-d'))
            ->where(fn ($query) => $query->whereNotNull('unit_nights.room_id')->orWhereNotNull('unit_nights.bed_id'))
            ->distinct()
            ->get(['unit_nights.room_id', 'unit_nights.bed_id']);
        $reasons = [];

        foreach ($inHouse as $night) {
            $reasons[(int) ($night->bed_id ?? $night->room_id)] = __('In house');
        }

        foreach ($unitsByRoom as $roomId => $unitIds) {
            if (in_array($roomId, $dirtyRoomIds, true)) {
                foreach ($unitIds as $unitId) {
                    $reasons[$unitId] ??= __('Dirty');
                }
            }
        }

        return $reasons;
    }

    private function stay(CarbonInterface $arrival, CarbonInterface $departure): ?Period
    {
        $first = $arrival->toImmutable()->startOfDay();
        $last = $departure->toImmutable()->startOfDay()->subDay();

        return $last->lt($first) ? null : Period::make($first, $last, Precision::DAY(), Boundaries::EXCLUDE_NONE());
    }

    /**
     * The nights of the stay on which each room or bed is blocked or already assigned, by unit id. A live day use (not
     * released, on a unit that holds inventory) takes its room: on the arrival date when it ends after the arrival time,
     * on the departure date when it starts before the departure time (counted on the last night), and on any date in
     * between. Beds are never taken by a day use.
     *
     * @param  array<int, list<int>>  $unitsByRoom
     * @param  int|list<int>|null  $exceptUnitId
     * @return array<int, list<string>>
     */
    private function takenNights(RoomType $roomType, array $unitsByRoom, Period $stay, int|array|null $exceptUnitId, ?string $arrivalTime, ?string $departureTime): array
    {
        $taken = [];

        foreach ($this->availability->blockedUnits($roomType, $unitsByRoom, $stay) as $date => $ids) {
            foreach (array_keys($ids) as $id) {
                $taken[$id][] = $date;
            }
        }

        $assigned = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $roomType->property_id)
            ->where('reservation_units.room_type_id', $roomType->id)
            ->whereIn('reservation_units.status', array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->whereBetween('unit_nights.date', [$stay->includedStart()->format('Y-m-d'), $stay->includedEnd()->format('Y-m-d')])
            ->when($exceptUnitId !== null, fn ($query) => $query->whereNotIn('reservation_units.id', (array) $exceptUnitId))
            ->where(fn ($query) => $query->whereNotNull('unit_nights.room_id')->orWhereNotNull('unit_nights.bed_id'))
            ->get(['unit_nights.room_id', 'unit_nights.bed_id', 'unit_nights.date']);

        foreach ($assigned as $night) {
            $taken[(int) ($night->bed_id ?? $night->room_id)][] = $night->date->toDateString();
        }

        foreach ($this->takenByDayUse($roomType, $unitsByRoom, $stay, $exceptUnitId, $arrivalTime, $departureTime) as $roomId => $dates) {
            $taken[$roomId] = [...($taken[$roomId] ?? []), ...$dates];
        }

        return $taken;
    }

    /**
     * @param  array<int, list<int>>  $unitsByRoom
     * @param  int|list<int>|null  $exceptUnitId
     * @return array<int, list<string>> The nights taken by live day use blocks not vacated early, by room id.
     */
    private function takenByDayUse(RoomType $roomType, array $unitsByRoom, Period $stay, int|array|null $exceptUnitId, ?string $arrivalTime, ?string $departureTime): array
    {
        if ($roomType->sell_unit !== SellUnit::Room || $unitsByRoom === []) {
            return [];
        }

        $first = $stay->includedStart()->format('Y-m-d');
        $last = $stay->includedEnd()->format('Y-m-d');
        $departureDate = CarbonImmutable::parse($last)->addDay()->toDateString();
        $settings = PropertySetting::query()->where('property_id', $roomType->property_id)->first();
        $arrives = $this->normalize($arrivalTime ?? $settings->check_in_time ?? '15:00');
        $departs = $this->normalize($departureTime ?? $settings->check_out_time ?? '11:00');
        $blocks = UnitDayUse::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_day_uses.reservation_unit_id')
            ->where('reservation_units.property_id', $roomType->property_id)
            ->whereIn('reservation_units.status', array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->whereIn('unit_day_uses.room_id', array_keys($unitsByRoom))
            ->whereNull('unit_day_uses.released_at')
            ->whereNull('unit_day_uses.vacated_at')
            ->whereBetween('unit_day_uses.date', [$first, $departureDate])
            ->when($exceptUnitId !== null, fn ($query) => $query->whereNotIn('reservation_units.id', (array) $exceptUnitId))
            ->get(['unit_day_uses.room_id', 'unit_day_uses.date', 'unit_day_uses.starts_at', 'unit_day_uses.ends_at']);
        $taken = [];

        foreach ($blocks as $block) {
            $date = $block->date->toDateString();

            if ($date === $first) {
                $overlaps = $block->ends_at > $arrives;
                $night = $date;
            } elseif ($date === $departureDate) {
                $overlaps = $block->starts_at < $departs;
                $night = $last;
            } else {
                $overlaps = true;
                $night = $date;
            }

            if ($overlaps) {
                $taken[(int) $block->room_id][] = $night;
            }
        }

        return $taken;
    }

    private function normalize(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
