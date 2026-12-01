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
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Where guests travel between, by boat or by road, with the default price, seats and vehicle. Its departures are the
 * timetable and fill in only what differs. Soft deleted once no departure is on and no open booking has a trip on it; see
 * docs/soft-delete.md.
 * See docs/24-transportation/02-data-model.md#tables.
 *
 * @property int $id
 * @property int $property_id
 * @property TransportMode $mode
 * @property string $name
 * @property string $place Where guests are picked up (In) or dropped (Out).
 * @property int|null $minutes
 * @property int|null $seats
 * @property int|null $per_person_charge_item_id
 * @property int|null $private_charge_item_id
 * @property int|null $default_vehicle_id
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read int|null $departures_count Set by withCount('departures').
 */
#[Fillable(['property_id', 'mode', 'name', 'place', 'minutes', 'seats', 'per_person_charge_item_id', 'private_charge_item_id', 'default_vehicle_id', 'active'])]
class TransportRoute extends Model
{
    /** @use HasFactory<TransportRouteFactory> */
    use HasFactory, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mode' => TransportMode::class, 'minutes' => 'integer', 'seats' => 'integer', 'active' => 'boolean'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<ChargeItem, $this> */
    public function perPersonChargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class, 'per_person_charge_item_id');
    }

    /** @return BelongsTo<ChargeItem, $this> */
    public function privateChargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class, 'private_charge_item_id');
    }

    /** @return BelongsTo<TransportVehicle, $this> */
    public function defaultVehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'default_vehicle_id');
    }

    /** @return HasMany<TransportDeparture, $this> */
    public function departures(): HasMany
    {
        return $this->hasMany(TransportDeparture::class);
    }

    /** @param Builder<TransportRoute> $query */
    public function scopeOfMode(Builder $query, TransportMode $mode): void
    {
        $query->where('mode', $mode->value);
    }
}
