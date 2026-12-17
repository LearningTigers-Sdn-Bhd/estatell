<?php

namespace App\Services\Transfers;

use App\Data\Transfers\TransferRunRowData;
use App\Data\Transfers\VanJobData;
use App\Enums\RunKind;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use App\Models\Property;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;
use App\Services\Reservations\ReservationRoomBox;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The run sheet of a date range (one date or up to 31): every transfer in of units arriving on a date of the range and
 * every transfer out of units leaving on one, for units that are Confirmed, CheckedIn or CheckedOut, sorted by date and
 * pick-up time. A transfer has no date of its own: it is the unit's arrival date (In) or departure date (Out). Each part of a transfer in parts is its
 * own row, so each can go on its own van.
 * See docs/24-transportation/09-transfers-page.md#list-tab.
 */
class TransferRunSheet
{
    /** The longest date range of the List tab and its exports, counting both ends. */
    public const int MAX_DAYS = 31;

    public function __construct(private ReservationRoomBox $roomBox) {}

    /**
     * @return list<TransferRunRowData>
     */
    public function rows(Property $property, CarbonImmutable $from, bool $canViewGuest, ?CarbonImmutable $to = null): array
    {
        $transfers = $this->inDateOrder($this->query($property, $from, $to)
            ->with(['transportRoute', 'transportRun.crew', 'reservationUnit.reservation.booker', 'reservationUnit.roomType', 'reservationUnit.guests.guest'])
            ->get());
        $unitIds = fn (TransportDirection $direction): array => array_values(array_map(intval(...), $transfers
            ->where('direction', $direction)
            ->pluck('reservation_unit_id')
            ->unique()
            ->all()));
        $rooms = [
            TransportDirection::In->value => $this->roomBox->assignmentsForUnits($unitIds(TransportDirection::In)),
            TransportDirection::Out->value => $this->roomBox->lastNightAssignmentsForUnits($unitIds(TransportDirection::Out)),
        ];

        $partCounts = $this->partCounts($transfers);

        return array_values($transfers
            ->map(fn (UnitTransportLeg $transfer): TransferRunRowData => TransferRunRowData::fromModel(
                $transfer,
                $rooms[$transfer->direction->value][$transfer->reservation_unit_id] ?? null,
                $canViewGuest,
                $partCounts[$transfer->id] ?? 1,
                $property->name,
            ))
            ->all());
    }

    /**
     * How many parts the transfer of each row has, keyed by transfer id. Every part of a transfer is on the same date,
     * so the rows of a range that holds the date hold them all.
     *
     * @param  iterable<UnitTransportLeg>  $transfers
     * @return array<int, int>
     */
    public function partCounts(iterable $transfers): array
    {
        $counts = [];

        foreach (collect($transfers)->groupBy(fn (UnitTransportLeg $transfer): string => $transfer->reservation_unit_id.'-'.$transfer->direction->value) as $parts) {
            foreach ($parts as $transfer) {
                $counts[$transfer->id] = $parts->count();
            }
        }

        return $counts;
    }

    /**
     * The van jobs of the date range (`to` defaults to `from`), by date and leave time. The Transfers page and the
     * Transfer manifest both read them.
     * See docs/24-transportation/09-transfers-page.md#van-jobs.
     *
     * @return list<VanJobData>
     */
    public function jobs(Property $property, CarbonImmutable $from, ?CarbonImmutable $to = null): array
    {
        return array_values(TransportRun::query()
            ->ofMode(TransportMode::Road)
            ->where('property_id', $property->id)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', ($to ?? $from)->toDateString())
            ->where('kind', RunKind::Job->value)
            ->with(['vehicle', 'crew'])
            ->orderBy('date')
            ->orderBy('leaves_at')
            ->orderBy('id')
            ->get()
            ->map(fn (TransportRun $job): VanJobData => VanJobData::fromModel($job))
            ->all());
    }

    /**
     * The date of a transfer: its unit's arrival date going in, its departure date going out (`Y-m-d`). Load the
     * transfer with `reservationUnit`.
     */
    public static function dateOf(UnitTransportLeg $transfer): string
    {
        $unit = $transfer->reservationUnit;

        return ($transfer->direction === TransportDirection::In ? $unit->arrival_date : $unit->departure_date)->toDateString();
    }

    /**
     * The transfers by date, keeping the query's pick-up order within a date (the sort is stable). Load them with `reservationUnit`.
     *
     * @param  Collection<int, UnitTransportLeg>  $transfers
     * @return Collection<int, UnitTransportLeg>
     */
    public function inDateOrder(Collection $transfers): Collection
    {
        return $transfers->sortBy(fn (UnitTransportLeg $transfer): string => self::dateOf($transfer))->values();
    }

    /**
     * The transfers of the date range (`to` defaults to `from`, both included) in pick-up order (pick-up time, then
     * id); `inDateOrder()` puts them by date. The Transfer manifest reads the same query, so the sheet and its exports
     * always list the same transfers.
     *
     * @return Builder<UnitTransportLeg>
     */
    public function query(Property $property, CarbonImmutable $from, ?CarbonImmutable $to = null): Builder
    {
        $first = $from->toDateString();
        $last = ($to ?? $from)->toDateString();
        $statuses = [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value];

        return UnitTransportLeg::query()->ofMode(TransportMode::Road)
            ->where('property_id', $property->id)
            ->whereHas('reservationUnit', fn (Builder $unit) => $unit->whereIn('status', $statuses))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $in) => $in
                    ->where('direction', TransportDirection::In->value)
                    ->whereHas('reservationUnit', fn (Builder $unit) => $unit->whereDate('arrival_date', '>=', $first)->whereDate('arrival_date', '<=', $last)))
                ->orWhere(fn (Builder $out) => $out
                    ->where('direction', TransportDirection::Out->value)
                    ->whereHas('reservationUnit', fn (Builder $unit) => $unit->whereDate('departure_date', '>=', $first)->whereDate('departure_date', '<=', $last))))
            ->orderBy('pickup_time')
            ->orderBy('id');
    }
}
