<?php

namespace App\Services\Rates;

use App\Data\Rates\MarketHistoryRowData;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Activitylog\Models\Activity;

/**
 * Who added, changed or deleted calendars and dates by hand, of the admins and of every property, newest first. It
 * reads the activity log. What a feed changes is not in it. See docs/08-rates/05-market-calendar.md#history.
 */
class MarketCalendarHistory
{
    public const int PER_PAGE = 25;

    private const array EVENTS = [
        'market_calendar.created', 'market_calendar.updated', 'market_calendar.deleted',
        'market_calendar.shown', 'market_calendar.hidden',
        'market_date.created', 'market_date.updated', 'market_date.deleted',
    ];

    /**
     * @param  string  $search  Part of the name of a record, a person or a property, or of a property code.
     * @param  string  $keptBy  `estatell` for what the admins keep, `hotels` for what the properties keep, or empty.
     * @return LengthAwarePaginator<int, MarketHistoryRowData>
     */
    public function paginate(string $search, string $keptBy): LengthAwarePaginator
    {
        $entries = Activity::query()
            ->whereIn('event', self::EVENTS)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $this->search($query, $search)))
            ->when($keptBy === 'estatell', fn (Builder $query) => $query->whereNull('properties->property_id'))
            ->when($keptBy === 'hotels', fn (Builder $query) => $query->whereNotNull('properties->property_id'))
            ->with('causer')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $properties = Property::query()
            ->whereKey($entries->getCollection()->map(fn (Activity $entry): mixed => $entry->properties['property_id'] ?? null)->filter()->unique()->all())
            ->get(['id', 'name', 'code'])->keyBy('id');

        return $entries->through(fn (Activity $entry): MarketHistoryRowData => MarketHistoryRowData::fromModel(
            $entry,
            $properties->get($entry->properties['property_id'] ?? 0),
        ));
    }

    /**
     * @param  Builder<Activity>  $query
     */
    private function search(Builder $query, string $search): void
    {
        $like = '%'.$search.'%';
        $propertyIds = Property::query()->whereLike('name', $like)->orWhereLike('code', $like)->pluck('id')
            ->map(fn (int $id): string => (string) $id)->all();

        $query->whereLike('properties->name', $like)
            ->orWhereLike('properties->old->name', $like)
            ->orWhereIn('properties->property_id', $propertyIds)
            ->orWhereHasMorph('causer', [User::class], fn (Builder $query) => $query->whereLike('name', $like)->orWhereLike('email', $like));
    }
}
