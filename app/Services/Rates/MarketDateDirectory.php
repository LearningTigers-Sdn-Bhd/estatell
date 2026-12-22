<?php

namespace App\Services\Rates;

use App\Data\Rates\MarketCalendarData;
use App\Data\Rates\MarketDateData;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\Property;
use App\Services\Property\MalaysianStates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Date;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * The list of holidays and events of the admins and of a property: one year, with search, filters and pages.
 * See docs/08-rates/05-market-calendar.md.
 */
class MarketDateDirectory
{
    public const int PER_PAGE = 25;

    /**
     * The props of the page, with the year, search, filters, order and page from the URL. For the admins these are the
     * shared calendars; for a property, those and its own, with only the dates that count for it. The dates of a
     * calendar the property hides are listed only when it filters on that calendar.
     *
     * @return array<string, mixed>
     */
    public function props(Request $request, ?Property $property = null): array
    {
        $year = $request->integer('year') ?: today('Asia/Kuala_Lumpur')->year;
        $year = max(2000, min(2100, $year));
        $calendars = $this->calendars($year, $property);
        $shownIds = $property === null ? $calendars->modelKeys() : MarketCalendar::query()->shownTo($property)->pluck('id')->all();
        $calendar = $request->string('filter.calendar')->toString();
        $filters = [
            'search' => $request->string('filter.search')->trim()->toString(),
            // A calendar that was just deleted no longer filters.
            'calendar' => $calendars->contains('id', (int) $calendar) ? $calendar : '',
            // A property already sees only its own state.
            'state' => $property === null ? $request->string('filter.state')->toString() : '',
            'show' => $request->string('filter.show')->toString(),
        ];
        $sort = $request->string('sort')->toString() === '-starts_on' ? '-starts_on' : 'starts_on';

        return [
            'calendars' => $calendars->map(fn (MarketCalendar $calendar): MarketCalendarData => MarketCalendarData::fromModel($calendar, $property, in_array($calendar->id, $shownIds, true)))->values(),
            'dates' => MarketDateData::collect($this->paginate($year, $filters, $sort, $property, $shownIds), PaginatedDataCollection::class),
            'year' => $year,
            'filters' => $filters,
            'sort' => $sort,
            'stateOptions' => MalaysianStates::options(),
        ];
    }

    /**
     * The calendars with the number of dates each has in the year (`dates_count`). A property's own come first.
     *
     * @return Collection<int, MarketCalendar>
     */
    private function calendars(int $year, ?Property $property): Collection
    {
        return MarketCalendar::query()
            ->seenBy($property)
            ->withCount(['dates' => fn (Builder $query) => $this->inYear($query, $year, $property)])
            ->orderByRaw('property_id IS NULL')->orderBy('id')
            ->get();
    }

    /**
     * @param  array{search: string, calendar: string, state: string, show: string}  $filters
     * @param  string  $sort  `starts_on` or `-starts_on`
     * @param  array<int, int>  $shownIds  The calendars listed when none is picked.
     * @return LengthAwarePaginator<int, MarketDate>
     */
    private function paginate(int $year, array $filters, string $sort, ?Property $property, array $shownIds): LengthAwarePaginator
    {
        $direction = $sort === '-starts_on' ? 'desc' : 'asc';

        return MarketDate::query()
            ->where(fn (Builder $query) => $this->inYear($query, $year, $property))
            ->when($filters['search'] !== '', fn (Builder $query) => $this->search($query, $filters['search']))
            ->whereIn('market_calendar_id', $filters['calendar'] === '' ? $shownIds : [(int) $filters['calendar']])
            ->when($filters['state'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereDoesntHave('states')
                ->orWhereHas('states', fn (Builder $query) => $query->where('state', $filters['state']))))
            ->when($filters['show'] === 'upcoming', fn (Builder $query) => $query->whereDate('ends_on', '>=', today('Asia/Kuala_Lumpur')->toDateString()))
            ->when($filters['show'] === 'may_change', fn (Builder $query) => $query->where('may_change', true))
            ->with(['calendar', 'states'])
            ->orderBy('starts_on', $direction)->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * The dates with a day in the year: for a property those that count for it, for the admins those no property added.
     *
     * @param  Builder<MarketDate>  $query
     */
    private function inYear(Builder $query, int $year, ?Property $property): void
    {
        $query->overlapping(Date::createFromDate($year, 1, 1), Date::createFromDate($year, 12, 31));

        $property === null ? $query->whereNull('market_dates.property_id') : $query->forProperty($property);
    }

    /**
     * Part of the name, the city or a state.
     *
     * @param  Builder<MarketDate>  $query
     */
    private function search(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->whereLike('name', $like)
            ->orWhereLike('city', $like)
            ->orWhereHas('states', fn (Builder $query) => $query->whereLike('state', $like)));
    }
}
