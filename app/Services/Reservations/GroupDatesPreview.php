<?php

namespace App\Services\Reservations;

use App\Actions\FrontDesk\ChangeGroupDatesResult;
use App\Actions\FrontDesk\UnitStayResult;
use App\Data\Reservations\GroupDatesPreviewData;
use App\Data\Reservations\GroupDatesPreviewLineData;
use App\Enums\StayType;
use App\Enums\UnitStatus;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Availability\AvailabilityService;
use App\Services\FrontDesk\CarriedRooms;
use App\Services\NightAudit\CurrentBusinessDate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What `ChangeGroupDates` will do to each picked unit, read only. The price of a unit comes from
 * `UnitActionPreview::dates()`, so it matches the one-unit form. Rooms left and room numbers are counted over the
 * units together, in the order of the save: five units cannot move into three free rooms, and two units cannot keep
 * the same room. See docs/18-front-desk/01-check-in-and-check-out.md#change-the-dates-of-a-group.
 */
class GroupDatesPreview
{
    public function __construct(
        private UnitActionPreview $unitActionPreview,
        private AvailabilityService $availability,
        private CarriedRooms $carriedRooms,
        private ReservationRoomBox $roomBox,
        private ReservationRefusals $refusals,
        private StayChangePreview $stayChangePreview,
        private CurrentBusinessDate $currentBusinessDate,
    ) {}

    /**
     * @param  list<int>  $unitIds
     * @param  CarbonImmutable|null  $newArrival  Null when each unit keeps its own arrival.
     */
    public function preview(Reservation $reservation, array $unitIds, ?CarbonImmutable $newArrival, CarbonImmutable $departure, bool $canChooseActivities = false): GroupDatesPreviewData
    {
        if ($newArrival !== null && $departure->lte($newArrival)) {
            return GroupDatesPreviewData::refused($this->refusals->message(UnitStayResult::REFUSAL_INVALID_STAY));
        }

        $units = $reservation->units()->whereIn('id', $unitIds)->with(['roomType', 'property', 'nights' => fn ($nights) => $nights->orderBy('date')])->orderBy('id')->get();
        $assigned = $this->roomBox->assignmentsForUnits(array_values(array_map(intval(...), $units->modelKeys())));
        $arrivals = $units->map(fn (ReservationUnit $unit): string => ($newArrival ?? $unit->arrival_date)->toDateString())->unique();
        $firstArrival = CarbonImmutable::parse($arrivals->min() ?? $departure);
        $left = [];

        foreach ($this->availability->nightsForRoomTypes($units->pluck('roomType')->unique('id'), $firstArrival, $departure) as $roomTypeId => $nights) {
            foreach ($nights as $night) {
                $left[$roomTypeId][$night->date->toDateString()] = $night->available;
            }
        }

        $claimed = [];
        $changing = [];
        $previousTotal = BigDecimal::zero();
        $newTotal = BigDecimal::zero();
        $lines = [];

        foreach ($units as $unit) {
            /** @var ReservationUnit $unit */
            $arrival = $newArrival ?? $unit->arrival_date->toImmutable()->startOfDay();
            $unchanged = $unit->arrival_date->isSameDay($arrival) && $unit->departure_date->isSameDay($departure);
            $refusal = match (true) {
                ! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true) => UnitStayResult::REFUSAL_INVALID_STATUS,
                $unit->stay_type === StayType::DayUse => UnitStayResult::REFUSAL_DAY_USE_UNIT,
                $unit->status === UnitStatus::CheckedIn && $departure->toDateString() < $unit->departure_date->toDateString() => ChangeGroupDatesResult::REFUSAL_SHORTER_IN_HOUSE,
                $unit->status === UnitStatus::CheckedIn && ! $unit->arrival_date->isSameDay($arrival) => UnitStayResult::REFUSAL_ARRIVAL_LOCKED,
                default => null,
            };
            $error = $refusal === null ? null : $this->refusals->message($refusal);
            $restricted = false;
            $needsRoom = false;

            if ($error === null && ! $unchanged) {
                $dates = $this->unitActionPreview->dates($unit, $arrival, $departure, withStayEffects: false);
                $runs = $this->unitActionPreview->addedRuns($arrival, $departure, $unit->arrival_date->toImmutable()->startOfDay(), $unit->departure_date->toImmutable()->startOfDay());
                $error = $dates->error;
                $restricted = $dates->restricted;

                if ($error === null && ! $this->takeNights($left[$unit->room_type_id], $runs)) {
                    $error = $this->refusals->message(UnitStayResult::REFUSAL_NOT_AVAILABLE);
                }

                if ($error === null) {
                    $needsRoom = $this->losesRoom($unit, $runs, $arrival, $departure, $claimed);
                    $previousTotal = $previousTotal->plus((string) $dates->previousTotal);
                    $newTotal = $newTotal->plus((string) $dates->newTotal);
                    $changing[] = [$unit, $arrival, $departure];
                }
            }

            $lines[] = new GroupDatesPreviewLineData(
                unitId: $unit->id,
                label: $unit->roomType->name.' · '.($assigned[$unit->id] ?? __('Not assigned')),
                unchanged: $error === null && $unchanged,
                restricted: $restricted,
                needsRoom: $needsRoom,
                error: $error,
            );
        }

        $complete = array_all($lines, fn (GroupDatesPreviewLineData $line): bool => $line->error === null)
            && array_any($lines, fn (GroupDatesPreviewLineData $line): bool => ! $line->unchanged);

        $businessDate = $this->currentBusinessDate->date($reservation->property);

        return new GroupDatesPreviewData(
            lines: $lines,
            nights: $arrivals->count() === 1 && $departure->gt($firstArrival) ? (int) $firstArrival->diffInDays($departure) : null,
            previousTotal: $complete ? (string) $previousTotal->toScale(2) : null,
            newTotal: $complete ? (string) $newTotal->toScale(2) : null,
            difference: $complete ? (string) $newTotal->minus($previousTotal)->toScale(2) : null,
            restricted: array_any($lines, fn (GroupDatesPreviewLineData $line): bool => $line->restricted),
            error: null,
            stayEffects: $complete && $businessDate !== null ? $this->stayChangePreview->effects($reservation->id, $changing, $businessDate, canChooseActivities: $canChooseActivities) : [],
        );
    }

    /**
     * Take one room or bed of the type on every added night, or nothing when a night has none left.
     *
     * @param  array<string, int>  $left  By date.
     * @param  list<non-empty-list<CarbonImmutable>>  $runs
     */
    private function takeNights(array &$left, array $runs): bool
    {
        $dates = array_map(fn (CarbonImmutable $date): string => $date->toDateString(), array_merge(...$runs));

        if (array_any($dates, fn (string $date): bool => $left[$date] < 1)) {
            return false;
        }

        foreach ($dates as $date) {
            $left[$date]--;
        }

        return true;
    }

    /**
     * Whether an added night cannot keep the unit's room or bed. A room that a unit before it keeps is taken too.
     *
     * @param  list<non-empty-list<CarbonImmutable>>  $runs
     * @param  array<string, true>  $claimed  By room type, room or bed, and date.
     */
    private function losesRoom(ReservationUnit $unit, array $runs, CarbonImmutable $arrival, CarbonImmutable $departure, array &$claimed): bool
    {
        $loses = false;

        foreach ($this->carriedRooms->forRuns($unit, $unit->roomType, $unit->nights, $runs, $arrival, $departure) as $entry) {
            if ($entry['carried'] === null) {
                continue;
            }

            $keys = array_map(fn (CarbonImmutable $date): string => $unit->room_type_id.':'.$entry['carried'].':'.$date->toDateString(), $entry['dates']);

            if (! $entry['free'] || array_any($keys, fn (string $key): bool => isset($claimed[$key]))) {
                $loses = true;

                continue;
            }

            $claimed += array_fill_keys($keys, true);
        }

        return $loses;
    }
}
