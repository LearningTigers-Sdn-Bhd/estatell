<?php

namespace App\Actions\ExtraBeds;

use App\Models\ExtraBed;
use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;
use App\Services\ExtraBeds\ExtraBedAvailability;
use Carbon\CarbonImmutable;

class ShiftExtraBedsWithStay
{
    public function __construct(
        private ExtraBedAvailability $availability,
        private SyncExtraBedCharges $syncCharges,
    ) {}

    /**
     * Fit the extra beds of a unit to its new dates, already saved. A bed for the first or last night follows that end
     * of the stay. When the whole stay moves, a bed for some nights moves with it. A bed is never past the stay. When
     * the type is not free on the new nights, the bed keeps the nights it has that are still in the stay, or goes when
     * none is; the stay change itself is never refused. `ReinstateUnit` passes the same dates, so each bed is checked
     * again (`$recheck`: the unit held no bed while cancelled). Call it inside the caller's transaction, with the unit
     * row locked. See docs/39-extra-beds/01-overview.md#stay-changes.
     *
     * @return list<string> The beds that lost nights, for the toast.
     */
    public function __invoke(ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture, CarbonImmutable $businessDate, bool $followArrival = true, bool $recheck = false): array
    {
        $beds = $unit->extraBeds()->orderBy('id')->get();

        if ($beds->isEmpty()) {
            return [];
        }

        $types = ExtraBed::query()->whereKey($beds->pluck('extra_bed_id')->unique()->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $arrival = CarbonImmutable::parse($unit->arrival_date->toDateString());
        $departure = CarbonImmutable::parse($unit->departure_date->toDateString());
        $oldFirst = CarbonImmutable::parse($oldArrival->toDateString());
        $oldLast = CarbonImmutable::parse($oldDeparture->toDateString());
        $moved = $followArrival && ! $arrival->equalTo($oldFirst) && ! $departure->equalTo($oldLast) ? (int) $oldFirst->diffInDays($arrival, false) : 0;
        $lost = [];

        foreach ($beds as $bed) {
            $type = $types->get($bed->extra_bed_id);
            $start = $bed->starts_on->equalTo($oldFirst) ? $arrival : $bed->starts_on->addDays($moved)->max($arrival);
            $end = $bed->ends_on->equalTo($oldLast) ? $departure : $bed->ends_on->addDays($moved)->min($departure);
            [$first, $last] = $this->freeNights($bed, $type, $start, $end, $recheck);

            if ($first === null || $last === null) {
                // Outside the stay, or taken: a bed with a charged night stays as history.
                if ($bed->addOns()->whereNotNull('folio_line_id')->doesntExist()) {
                    $lost[] = $type->name;
                    $bed->addOns()->delete();
                    $bed->delete();
                }

                continue;
            }

            if (! $first->equalTo($start) || ! $last->equalTo($end)) {
                $lost[] = $type->name;
            }

            $bed->fill(['starts_on' => $first->toDateString(), 'ends_on' => $last->toDateString()])->save();
            ($this->syncCharges)($bed->refresh(), $businessDate);
        }

        return $lost;
    }

    /**
     * The nights the bed gets: all it wants when the type is free, else those it already holds. After a reinstate it
     * holds none, so it gets all or nothing.
     *
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    private function freeNights(UnitExtraBed $bed, ExtraBed $type, CarbonImmutable $start, CarbonImmutable $end, bool $recheck): array
    {
        if ($end->lte($start)) {
            return [null, null];
        }

        $isShorter = ! $recheck && $start->gte($bed->starts_on) && $end->lte($bed->ends_on);

        if ($isShorter || $this->availability->firstFullNight($type, $start, $end, $bed->id) === null) {
            return [$start, $end];
        }

        $first = $start->max($bed->starts_on);
        $last = $end->min($bed->ends_on);

        return $recheck || $last->lte($first) ? [null, null] : [$first, $last];
    }
}
