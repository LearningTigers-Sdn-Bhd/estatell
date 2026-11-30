<?php

namespace App\Models;

use App\Enums\BoatDirection;
use App\Enums\BoatMode;
use Carbon\CarbonImmutable;
use Database\Factories\UnitBoatTripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property BoatDirection $direction
 * @property BoatMode $mode
 * @property int|null $boat_departure_id What was booked.
 * @property int|null $boat_sailing_id The boat it goes on; null is the date's main sailing of the departure.
 * @property string|null $note
 * @property CarbonImmutable|null $ticked_at When someone ticked on the manifest that the guests arrived or left.
 * @property int|null $ticked_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'reservation_unit_id', 'direction', 'mode', 'boat_departure_id', 'boat_sailing_id', 'note', 'ticked_at', 'ticked_by'])]
class UnitBoatTrip extends Model
{
    /** @use HasFactory<UnitBoatTripFactory> */
    use HasFactory;

    protected $table = 'unit_transport_legs';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'direction' => BoatDirection::class,
            'mode' => BoatMode::class,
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
        return $this->belongsTo(BoatDeparture::class);
    }

    /** @return BelongsTo<TransportRun, $this> */
    public function boatSailing(): BelongsTo
    {
        return $this->belongsTo(TransportRun::class);
    }

    /** @return HasMany<BoatTripAddOn, $this> The fare add-on rows this trip created. */
    public function addOns(): HasMany
    {
        return $this->hasMany(BoatTripAddOn::class);
    }
}
