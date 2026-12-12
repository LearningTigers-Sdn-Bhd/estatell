<?php

namespace App\Services\Housekeeping;

use App\Data\Housekeeping\HousekeepingBedBlockData;
use App\Data\Housekeeping\HousekeepingBedData;
use App\Data\Housekeeping\HousekeepingOutOfServiceData;
use App\Data\Housekeeping\HousekeepingRoomData;
use App\Enums\HousekeepingReason;
use App\Enums\HousekeepingStay;
use App\Enums\RemarkKind;
use App\Enums\SellUnit;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Bed;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reads the housekeeping board: one row for each active room on a date, with its status, block and the units that
 * arrive, depart or stay. It never writes. See docs/19-housekeeping/01-room-status-board.md.
 */
class HousekeepingBoardBuilder
{
    public function __construct(private RoomCleanings $roomCleanings) {}

    /**
     * Rows are ordered by `due`: departures by `departure_time`, then arrivals by `arrival_time`, then the other
     * rooms by room order, and rooms out of service last.
     *
     * @return list<HousekeepingRoomData>
     */
    public function rows(Property $property, CarbonImmutable $date, bool $canUpdate, bool $canInspect, bool $canBlock, bool $canEditTimes = false): array
    {
        $rooms = Room::query()
            ->where('property_id', $property->id)
            ->active()->ordered()
            ->with(['roomType', 'roomGroup', 'status.assignee', 'beds' => fn ($beds) => $beds->active()->ordered(), 'beds.status'])
            ->get();

        $blocks = RoomBlock::query()
            ->where('property_id', $property->id)
            ->open()->overlapping($date, $date)
            ->with('bed')
            ->orderBy('ends_on')
            ->get()
            ->groupBy('room_id');

        ['rooms' => $stays, 'beds' => $bedStays] = $this->stays($property, $date);
        $dateString = $date->toDateString();
        $cleanings = $this->roomCleanings->latestByRoom($property, $dateString);
        $timeZone = $property->loadMissing('settings')->settings->time_zone ?? config('app.timezone');

        $rows = $rooms->map(function (Room $room) use ($blocks, $stays, $bedStays, $canUpdate, $canInspect, $canBlock, $canEditTimes, $dateString, $cleanings, $timeZone): array {
            $roomBlocks = $blocks->get($room->id, collect());
            $wholeRoom = $roomBlocks->first(fn (RoomBlock $block): bool => $block->bed_id === null);
            $bedBlocks = $roomBlocks->filter(fn (RoomBlock $block): bool => $block->bed_id !== null)
                ->map(fn (RoomBlock $block): HousekeepingBedBlockData => HousekeepingBedBlockData::fromModel($block))
                ->values()->all();
            $stay = $stays->get($room->id, $this->emptyStay());
            $blockedBeds = $roomBlocks->pluck('bed_id')->filter()->all();
            $beds = $room->roomType->sell_unit === SellUnit::Bed
                ? array_values($room->beds->map(fn (Bed $bed): HousekeepingBedData => HousekeepingBedData::forBed(
                    $bed,
                    $wholeRoom !== null || in_array($bed->id, $blockedBeds, true),
                    $bedStays->get($bed->id),
                    $canUpdate,
                    $canInspect,
                ))->all())
                : [];

            $row = HousekeepingRoomData::forRoom(
                room: $room,
                outOfService: $wholeRoom === null ? null : HousekeepingOutOfServiceData::fromModel($wholeRoom),
                bedBlocks: array_values($bedBlocks),
                beds: $beds,
                stay: $stay['view'],
                reason: $stay['reason'],
                canUpdate: $canUpdate,
                canInspect: $canInspect,
                canBlock: $canBlock,
                date: $dateString,
                cleaning: $this->roomCleanings->state($room, $cleanings->get($room->id), $timeZone, $canUpdate, $canEditTimes, $wholeRoom !== null, $room->status->assigned_to !== null),
            );

            return ['row' => $row, 'due' => $wholeRoom !== null ? '3' : $stay['due']];
        })->all();

        usort($rows, fn (array $a, array $b): int => $a['due'] <=> $b['due']);

        return array_map(fn (array $item): HousekeepingRoomData => $item['row'], $rows);
    }

    /**
     * Group the units that touch the date by the room they use that day, and by the dorm bed, in one read.
     *
     * @return array{rooms: Collection<int, array{view: array{guest: ?string, adults: ?int, children: ?int, arrivalDate: ?string, arrivalTime: ?string, departureDate: ?string, departureTime: ?string, isStayOver: bool, stay: ?HousekeepingStay, guestRemark: ?string, counts: ?array{dueOut: int, checkedOut: int, arriving: int, arrived: int, inHouse: int, tonight: int, firstArrivalTime: ?string, lastDepartureTime: ?string}}, reason: ?HousekeepingReason, due: string}>, beds: Collection<int, array{stay: ?HousekeepingStay, guest: ?string, guestRemark: ?string}>}
     */
    private function stays(Property $property, CarbonImmutable $date): array
    {
        $units = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->where('stay_type', StayType::Overnight->value)
            ->whereIn('status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])
            ->whereDate('arrival_date', '<=', $date)
            ->whereDate('departure_date', '>=', $date)
            ->with([
                'nights' => fn ($query) => $query->whereDate('date', '>=', $date->subDay())->whereDate('date', '<=', $date),
                'nights.bed',
                'guests' => fn ($query) => $query->where('is_primary', true),
                'guests.guest',
                'reservation:id,booker_guest_id',
                'reservation.booker:id,full_name',
                'reservation.remarks' => fn ($query) => $query->where('kind', RemarkKind::Housekeeping->value),
                'remarks' => fn ($query) => $query->where('kind', RemarkKind::Housekeeping->value),
            ])
            ->get();

        $byRoom = [];
        $byBed = [];

        foreach ($units as $unit) {
            $departing = $unit->departure_date->toDateString() === $date->toDateString();

            if ($departing && $unit->status === UnitStatus::Confirmed) {
                continue;
            }

            $night = $unit->nights->first(fn ($candidate): bool => $candidate->date->toDateString() === ($departing ? $date->subDay() : $date)->toDateString());
            $roomId = $night->room_id ?? $night?->bed?->room_id;

            if ($roomId === null) {
                continue;
            }

            $byRoom[$roomId][] = ['unit' => $unit, 'departing' => $departing];

            if ($night->bed_id !== null) {
                $byBed[$night->bed_id][] = ['unit' => $unit, 'departing' => $departing];
            }
        }

        return [
            'rooms' => collect($byRoom)->map(fn (array $entries): array => $this->summarize($entries, $date)),
            'beds' => collect($byBed)->map(function (array $entries) use ($date): array {
                $view = $this->summarize($entries, $date)['view'];

                return ['stay' => $view['stay'], 'guest' => $view['guest'], 'guestRemark' => $view['guestRemark']];
            }),
        ];
    }

    /**
     * @param  list<array{unit: ReservationUnit, departing: bool}>  $entries
     * @return array{view: array{guest: ?string, adults: ?int, children: ?int, arrivalDate: ?string, arrivalTime: ?string, departureDate: ?string, departureTime: ?string, isStayOver: bool, stay: ?HousekeepingStay, guestRemark: ?string, counts: ?array{dueOut: int, checkedOut: int, arriving: int, arrived: int, inHouse: int, tonight: int, firstArrivalTime: ?string, lastDepartureTime: ?string}}, reason: ?HousekeepingReason, due: string}
     */
    private function summarize(array $entries, CarbonImmutable $date): array
    {
        $departing = collect($entries)->first(fn (array $entry): bool => $entry['departing'])['unit'] ?? null;
        $present = collect($entries)->first(fn (array $entry): bool => ! $entry['departing'] && $entry['unit']->status === UnitStatus::CheckedIn && $entry['unit']->arrival_date->toDateString() < $date->toDateString())['unit'] ?? null;
        $arriving = collect($entries)->first(fn (array $entry): bool => ! $entry['departing'] && ! ($entry['unit']->status === UnitStatus::CheckedIn && $entry['unit']->arrival_date->toDateString() < $date->toDateString()))['unit'] ?? null;

        // Tonight's party: the guests who sleep in the room tonight, or the departing ones on a room nobody arrives in.
        // A room sold by the bed adds up every unit of tonight.
        $tonight = collect($entries)->reject(fn (array $entry): bool => $entry['departing'])->pluck('unit');
        $party = $tonight->isEmpty() ? collect($entries)->pluck('unit') : $tonight;
        $guestUnit = $present ?? $arriving ?? $departing;
        $inHouse = ($departing !== null && $departing->status === UnitStatus::CheckedIn) || $present !== null;

        $reason = match (true) {
            $departing !== null && $departing->status === UnitStatus::CheckedOut => HousekeepingReason::Departed,
            $inHouse => HousekeepingReason::StayOver,
            default => null,
        };

        // The departing guest still in the room comes first: housekeeping must not go in yet.
        $stay = match (true) {
            $departing !== null && $departing->status === UnitStatus::CheckedIn => HousekeepingStay::DueOut,
            $present !== null || $arriving?->status === UnitStatus::CheckedIn => HousekeepingStay::InHouse,
            $departing !== null => HousekeepingStay::CheckedOut,
            $arriving !== null => HousekeepingStay::Arriving,
            default => null,
        };

        $due = match (true) {
            $departing !== null => '0'.substr($departing->departure_time, 0, 5),
            $arriving !== null => '1'.substr($arriving->arrival_time, 0, 5),
            default => '2',
        };

        return [
            'view' => [
                // A unit without a primary guest is the booker's stay, as on the kiosk.
                'guest' => $guestUnit === null ? null : ($guestUnit->guests->first()->guest ?? $guestUnit->reservation->booker)?->full_name,
                'adults' => (int) $party->sum('adults'),
                'children' => (int) $party->sum('children'),
                'arrivalDate' => $arriving?->arrival_date->toDateString(),
                'arrivalTime' => $arriving === null ? null : substr($arriving->arrival_time, 0, 5),
                'departureDate' => $departing?->departure_date->toDateString(),
                'departureTime' => $departing === null ? null : substr($departing->departure_time, 0, 5),
                'isStayOver' => $present !== null,
                'stay' => $stay,
                // The housekeeping remarks (the booking's and the room's) of the guests who sleep here tonight, or of those arriving.
                'guestRemark' => $this->guestRemark($party),
                // A dorm row shows these counts in place of one bed's guest and dates. One unit is one bed.
                'counts' => $this->counts($entries, $date),
            ],
            'reason' => $reason,
            'due' => $due,
        ];
    }

    /**
     * How the units of a room stand today, for a dorm row: due out (still in, leaving today), checked out (left today),
     * arriving (not in yet), arrived (checked in today), in house (checked in, staying tonight, arrived today or before)
     * and tonight's beds taken. The first time still to arrive and the last time still to leave.
     *
     * @param  list<array{unit: ReservationUnit, departing: bool}>  $entries
     * @return array{dueOut: int, checkedOut: int, arriving: int, arrived: int, inHouse: int, tonight: int, firstArrivalTime: ?string, lastDepartureTime: ?string}
     */
    private function counts(array $entries, CarbonImmutable $date): array
    {
        $day = $date->toDateString();
        $entries = collect($entries);
        $dueOut = $entries->filter(fn (array $entry): bool => $entry['departing'] && $entry['unit']->status === UnitStatus::CheckedIn)->pluck('unit');
        $arriving = $entries->filter(fn (array $entry): bool => ! $entry['departing'] && $entry['unit']->status === UnitStatus::Confirmed)->pluck('unit');
        $staying = $entries->filter(fn (array $entry): bool => ! $entry['departing'] && $entry['unit']->status === UnitStatus::CheckedIn)->pluck('unit');

        return [
            'dueOut' => $dueOut->count(),
            'checkedOut' => $entries->filter(fn (array $entry): bool => $entry['departing'] && $entry['unit']->status === UnitStatus::CheckedOut)->count(),
            'arriving' => $arriving->count(),
            'arrived' => $staying->filter(fn (ReservationUnit $unit): bool => $unit->arrival_date->toDateString() === $day)->count(),
            'inHouse' => $staying->count(),
            'tonight' => $entries->reject(fn (array $entry): bool => $entry['departing'])->count(),
            'firstArrivalTime' => $arriving->isEmpty() ? null : substr((string) $arriving->min('arrival_time'), 0, 5),
            'lastDepartureTime' => $dueOut->isEmpty() ? null : substr((string) $dueOut->max('departure_time'), 0, 5),
        ];
    }

    /**
     * The housekeeping remarks of the party's bookings and units, each once, joined with " · ". Expects
     * `reservation.remarks` and `remarks` loaded with the housekeeping kind only. See docs/12-reservations/16-remarks.md.
     *
     * @param  Collection<int, ReservationUnit>  $party
     */
    private function guestRemark(Collection $party): ?string
    {
        $remarks = $party
            ->flatMap(fn (ReservationUnit $unit) => [...$unit->reservation->remarks->pluck('body'), ...$unit->remarks->pluck('body')])
            ->unique()
            ->values();

        return $remarks->isEmpty() ? null : $remarks->implode(' · ');
    }

    /**
     * @return array{view: array{guest: ?string, adults: ?int, children: ?int, arrivalDate: ?string, arrivalTime: ?string, departureDate: ?string, departureTime: ?string, isStayOver: bool, stay: ?HousekeepingStay, guestRemark: ?string, counts: ?array{dueOut: int, checkedOut: int, arriving: int, arrived: int, inHouse: int, tonight: int, firstArrivalTime: ?string, lastDepartureTime: ?string}}, reason: ?HousekeepingReason, due: string}
     */
    private function emptyStay(): array
    {
        return [
            'view' => ['guest' => null, 'adults' => null, 'children' => null, 'arrivalDate' => null, 'arrivalTime' => null, 'departureDate' => null, 'departureTime' => null, 'isStayOver' => false, 'stay' => null, 'guestRemark' => null, 'counts' => null],
            'reason' => null,
            'due' => '2',
        ];
    }
}
