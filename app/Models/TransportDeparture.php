<?php

namespace App\Models;

use App\Enums\TransportDirection;
use Carbon\CarbonImmutable;
use Database\Factories\TransportDepartureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One boat that runs every day at the same time, in one direction, on a route (`transport_departures`). Its pick-up point
 * names its route. See docs/24-transportation/02-data-model.md#tables.
 *
 * @property int $id
 * @property int $property_id
 * @property int $transport_route_id
 * @property TransportDirection $direction
 * @property string $leaves_at Time of day, HH:MM:SS.
 * @property string $arrives_at Time of day, HH:MM:SS.
 * @property string|null $pickup_point
 * @property int|null $seats
 * @property int|null $charge_item_id The fare.
 * @property int|null $default_vehicle_id Default boat from settings.
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int $departures Set by a selectRaw alias of count(*) in TransportFares.
 */
#[Fillable(['transport_route_id', 'direction', 'leaves_at', 'arrives_at', 'pickup_point', 'seats', 'charge_item_id', 'default_vehicle_id', 'active'])]
class TransportDeparture extends Model
{
    /** @use HasFactory<TransportDepartureFactory> */
    use HasFactory;

    protected $table = 'transport_departures';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'direction' => TransportDirection::class,
            'seats' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<TransportRoute, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'transport_route_id')->withTrashed();
    }

    /** @return BelongsTo<ChargeItem, $this> */
    public function chargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class);
    }

    /** @return BelongsTo<TransportVehicle, $this> */
    public function defaultBoat(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'default_vehicle_id');
    }

    /**
     * The default crew: one member is in charge (`pivot->in_charge`), the rest are assistants.
     *
     * @return BelongsToMany<TransportCrewMember, $this>
     */
    public function crew(): BelongsToMany
    {
        return $this->belongsToMany(TransportCrewMember::class, 'transport_departure_crew', 'transport_departure_id', 'transport_crew_id')
            ->withPivot('in_charge')
            ->withTimestamps()
            ->orderByDesc('transport_departure_crew.in_charge')
            ->orderBy('transport_crew.name');
    }

    /** @param Builder<TransportDeparture> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('leaves_at')->orderBy('id');
    }
}
