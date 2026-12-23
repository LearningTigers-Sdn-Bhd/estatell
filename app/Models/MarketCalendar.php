<?php

namespace App\Models;

use App\Enums\HolidaySource;
use Carbon\CarbonImmutable;
use Database\Factories\MarketCalendarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A list of holidays or events that move demand. One without a property is shared: platform admins keep it and every
 * property sees it. One with a property is kept and seen by that property only. One with a `source` is shared, filled
 * by a feed, and its dates are not edited by hand. See docs/08-rates/05-market-calendar.md.
 *
 * @property int $id
 * @property int|null $property_id
 * @property string $name
 * @property HolidaySource|null $source
 * @property bool $reminds_hotels Set by admins, for a shared calendar only.
 * @property bool $shown_at_first Whether a property sees it before it has made a choice.
 * @property bool $takes_property_dates Whether properties add dates of their own to this shared calendar.
 * @property CarbonImmutable|null $synced_at
 * @property-read int|null $dates_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'name', 'source', 'reminds_hotels', 'shown_at_first', 'takes_property_dates', 'synced_at'])]
class MarketCalendar extends Model
{
    /** @use HasFactory<MarketCalendarFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => HolidaySource::class,
            'reminds_hotels' => 'boolean',
            'shown_at_first' => 'boolean',
            'takes_property_dates' => 'boolean',
            'synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * The shared calendars, and those of the property when one is given.
     *
     * @param  Builder<MarketCalendar>  $query
     */
    public function scopeSeenBy(Builder $query, ?Property $property): void
    {
        $query->where(fn (Builder $query): Builder => $query
            ->whereNull('property_id')
            ->when($property !== null, fn (Builder $query): Builder => $query->orWhere('property_id', $property?->id)));
    }

    /**
     * The calendars whose dates can count for the property: the shared ones and its own. The Malaysian feeds leave out a
     * property in another country.
     *
     * @param  Builder<MarketCalendar>  $query
     */
    public function scopeCountingFor(Builder $query, Property $property): void
    {
        $query
            ->seenBy($property)
            ->when(! in_array($property->country_code, [null, 'MY'], true), fn (Builder $query): Builder => $query->whereNull('source'));
    }

    /**
     * The calendars on the rate calendar of the property: its own, and the shared ones it shows.
     *
     * @param  Builder<MarketCalendar>  $query
     */
    public function scopeShownTo(Builder $query, Property $property): void
    {
        $chose = fn (bool $shown) => fn (Builder $query): Builder => $query->where('property_id', $property->id)->where('shown', $shown);

        $query->where(fn (Builder $query): Builder => $query
            ->where('property_id', $property->id)
            ->orWhere(fn (Builder $query): Builder => $query
                ->whereNull('property_id')
                ->where(fn (Builder $query): Builder => $query
                    ->whereHas('choices', $chose(true))
                    ->orWhere(fn (Builder $query): Builder => $query->where('shown_at_first', true)->whereDoesntHave('choices', $chose(false))))));
    }

    /**
     * @return HasMany<MarketCalendarChoice, $this>
     */
    public function choices(): HasMany
    {
        return $this->hasMany(MarketCalendarChoice::class);
    }

    /**
     * @return HasMany<MarketDate, $this>
     */
    public function dates(): HasMany
    {
        return $this->hasMany(MarketDate::class);
    }
}
