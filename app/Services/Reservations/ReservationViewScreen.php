<?php

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewRule;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\ReservationView;
use Carbon\CarbonImmutable;

/**
 * What a saved view keeps of the reservations list on screen: the rule, filters, dates, sort and grouping, never the search. The
 * dates become relative to the business date, so only quick dates can be saved. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
class ReservationViewScreen
{
    /**
     * The offset and span of each quick date of the stay filter, as in `quick-dates.ts`: From today, Today, Tomorrow,
     * Next 7 days, Next 30 days and All dates.
     */
    private const array STAY_QUICK_DATES = [[0, null], [0, 1], [1, 1], [0, 7], [0, 30], [null, null]];

    /**
     * Today and Tomorrow, the quick dates of the Arrivals and Departures rules.
     */
    private const array DAY_QUICK_DATES = [[0, null], [1, null]];

    public function __construct(
        private ReservationDirectory $directory,
        private ReservationFilterOptions $filterOptions,
    ) {}

    /**
     * The values a view keeps of the filters. Statuses apply to the All rule only, and Everyone to Arrivals and
     * Departures only.
     *
     * @return array{rule: ReservationViewRule, statuses: list<ReservationStatus>, sources: list<int>, companies: list<int>, sales_people: list<int>, market_segments: list<int>, remark_kinds: list<RemarkKind>, shows_everyone: bool, date_offset_days: ?int, date_span_days: ?int, sort: string, group_by: ReservationGrouping}
     */
    public function values(Property $property, ReservationListFiltersData $filters): array
    {
        [$offset, $span] = $this->relativeDates($property, $filters);

        return [
            'rule' => $filters->rule,
            'statuses' => $filters->rule === ReservationViewRule::All ? $filters->statuses : [],
            'sources' => $filters->sources,
            'companies' => $filters->companies,
            'sales_people' => $filters->salesPeople,
            'market_segments' => $filters->marketSegments,
            'remark_kinds' => $filters->remarks,
            'shows_everyone' => $filters->rule->movement() !== null && $filters->everyone,
            'date_offset_days' => $offset,
            'date_span_days' => $span,
            'sort' => $filters->sort,
            'group_by' => $filters->groupBy,
        ];
    }

    /**
     * Why the filters cannot be saved, or null. The dates must be a quick date or those the view already has, and the
     * sources, companies, sales people and segments all the property's.
     */
    public function problem(Property $property, ReservationListFiltersData $filters, ReservationView $view): ?string
    {
        $isMovement = $filters->rule->movement() !== null;
        $allowed = [
            ...($isMovement ? self::DAY_QUICK_DATES : self::STAY_QUICK_DATES),
            [$view->date_offset_days, $isMovement ? null : $view->date_span_days],
        ];
        $hasOnlyEnd = $filters->stayFrom === null && $filters->stayTo !== null;

        if ($hasOnlyEnd || ! in_array($this->relativeDates($property, $filters), $allowed, true)) {
            return __('Pick a quick date to save. Other calendar dates cannot be saved.');
        }

        if ($filters->sources !== [] && BookingSource::query()->where('property_id', $property->id)->whereKey($filters->sources)->count() !== count($filters->sources)) {
            return __('A source on screen no longer exists. Pick the sources again first.');
        }

        if ($filters->companies !== [] || $filters->salesPeople !== [] || $filters->marketSegments !== []) {
            $options = $this->filterOptions->all($property);
            $unknown = fn (array $ids, array $listed): bool => array_diff(array_map(strval(...), $ids), array_column($listed, 'value')) !== [];

            if ($unknown($filters->companies, $options['companies']) || $unknown($filters->salesPeople, $options['salesPeople']) || $unknown($filters->marketSegments, $options['marketSegments'])) {
                return __('A company, sales person or segment on screen is no longer in use. Pick them again first.');
            }
        }

        return null;
    }

    /**
     * The offset and span of the filters' dates from the business date: All dates is no offset and an open end no span.
     * The Arrivals and Departures rules carry their one day in both ends and have no span.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function relativeDates(Property $property, ReservationListFiltersData $filters): array
    {
        if ($filters->stayFrom === null) {
            return [null, null];
        }

        $from = CarbonImmutable::parse($filters->stayFrom);
        $businessDate = CarbonImmutable::parse($this->directory->defaultStayFrom($property)->toDateString());
        $offset = (int) $businessDate->diffInDays($from, false);

        return $filters->rule->movement() !== null || $filters->stayTo === null
            ? [$offset, null]
            : [$offset, (int) $from->diffInDays(CarbonImmutable::parse($filters->stayTo), false) + 1];
    }
}
