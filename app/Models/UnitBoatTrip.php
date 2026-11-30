<?php

namespace App\Models;

use App\Enums\BoatMode;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use Carbon\CarbonImmutable;
use Database\Factories\UnitBoatTripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How one unit goes in or out by boat. One row per unit and direction. A scheduled trip points at a departure.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_unit_id
 * @property TransportDirection $direction
 * @property TransportMode $mode Always boat: land transfers are the road legs of the same table.
 * @property BoatMode $charge_type
 * @property int|null $transport_departure_id What was booked.
 * @property int|null $transport_run_id The boat it goes on; null is the date's main sailing of the departure.
 * @property string|null $note
 * @property CarbonImmutable|null $ticked_at When someone ticked on the manifest that the guests arrived or left.
 * @property int|null $ticked_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'reservation_unit_id', 'direction', 'charge_type', 'transport_departure_id', 'transport_run_id', 'note', 'ticked_at', 'ticked_by'])]
class UnitBoatTrip extends Model
{
    /** @use HasFactory<UnitBoatTripFactory> */
    use HasFactory;

    protected $table = 'unit_transport_legs';

    /** @var array<string, string> */
    protected $attributes = ['mode' => 'boat'];

    /** Every query reads boat legs only: land transfers share the table as road legs. */
    protected static function booted(): void
    {
        static::addGlobalScope('mode', fn (Builder $query) => $query->where('unit_transport_legs.mode', TransportMode::Boat->value));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'direction' => TransportDirection::class,
            'mode' => TransportMode::class,
            'charge_type' => BoatMode::class,
            'ticked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ReservationUnit, $this> */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /** @return BelongsTo<BoatDeparture, $this> */
    public function boatDeparture(): BelongsTo
    {
        return $this->belongsTo(BoatDeparture::class, 'transport_departure_id');
    }

    /** @return BelongsTo<TransportRun, $this> */
    public function transportRun(): BelongsTo
    {
        return $this->belongsTo(TransportRun::class, 'transport_run_id');
    }

    /** @return HasMany<BoatTripAddOn, $this> The fare add-on rows this trip created. */
    public function addOns(): HasMany
    {
        return $this->hasMany(BoatTripAddOn::class, 'unit_transport_leg_id');
    }
}
