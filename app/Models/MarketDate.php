<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\MarketDateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One holiday or event, from its first to its last day (both included). Without states it counts everywhere. One with a
 * property was added by it, to its own calendar or a shared one, and is seen by that property only.
 *
 * @property int $id
 * @property int $market_calendar_id
 * @property int|null $property_id
 * @property string $name
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $city
 * @property bool $may_change
 * @property int|null $source_year The year the feed listed it under, which for a school year is not always the year it starts in.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read MarketCalendar $calendar
 */
#[Fillable(['market_calendar_id', 'property_id', 'name', 'starts_on', 'ends_on', 'city', 'may_change', 'source_year'])]
class MarketDate extends Model
{
    /** @use HasFactory<MarketDateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'may_change' => 'boolean',
            'source_year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MarketCalendar, $this>
     */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(MarketCalendar::class, 'market_calendar_id');
    }

    /**
     * @return HasMany<MarketDateState, $this>
     */
    public function states(): HasMany
    {
        return $this->hasMany(MarketDateState::class)->orderBy('state');
    }

    /**
     * @return HasMany<MarketDateReminder, $this>
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(MarketDateReminder::class);
    }

    /**
     * Dates with at least one day in the range.
     *
     * @param  Builder<MarketDate>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString());
    }

    /**
     * Dates that count for the property: those of its state and those without states, from the shared calendars and
     * its own, without the dates other properties added. The Malaysian feeds leave out a property in another country.
     *
     * @param  Builder<MarketDate>  $query
     */
    public function scopeForProperty(Builder $query, Property $property): void
    {
        $query
            ->where(fn (Builder $query): Builder => $query->whereNull('market_dates.property_id')->orWhere('market_dates.property_id', $property->id))
            ->where(fn (Builder $query): Builder => $query
                ->whereDoesntHave('states')
                ->orWhereHas('states', fn (Builder $query): Builder => $query->where('state', $property->state_code)))
            ->whereHas('calendar', fn (Builder $query): Builder => $query
                ->seenBy($property)
                ->when(! in_array($property->country_code, [null, 'MY'], true), fn (Builder $query): Builder => $query->whereNull('source')));
    }

    /**
     * Dates on the rate calendar of the property: those that count for it, without the calendars it hides.
     *
     * @param  Builder<MarketDate>  $query
     */
    public function scopeShownTo(Builder $query, Property $property): void
    {
        $query->forProperty($property)->whereHas('calendar', fn (Builder $query): Builder => $query->shownTo($property));
    }
}
