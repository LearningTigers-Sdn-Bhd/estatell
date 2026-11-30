<?php

namespace App\Models;

use App\Enums\TransportMode;
use Carbon\CarbonImmutable;
use Database\Factories\TransportRouteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where guests travel between, by boat or by road. Its departures are the timetable. A boat route is named after its
 * pick-up point until routes get their own settings. Never deleted while a departure uses it.
 * See docs/24-transportation/07-transportation.md#data-model.
 *
 * @property int $id
 * @property int $property_id
 * @property TransportMode $mode
 * @property string $name
 * @property string $place
 * @property int|null $minutes
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'mode', 'name', 'place', 'minutes', 'active'])]
class TransportRoute extends Model
{
    /** @use HasFactory<TransportRouteFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mode' => TransportMode::class, 'minutes' => 'integer', 'active' => 'boolean'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<BoatDeparture, $this> */
    public function departures(): HasMany
    {
        return $this->hasMany(BoatDeparture::class);
    }

    /** @param Builder<TransportRoute> $query */
    public function scopeOfMode(Builder $query, TransportMode $mode): void
    {
        $query->where('mode', $mode->value);
    }
}
