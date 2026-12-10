<?php

namespace App\Models;

use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use Carbon\CarbonImmutable;
use Database\Factories\UnitTransportLegFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One room travelling one way in one mode (Decision 6), or one part of that journey. At most one per unit, mode,
 * direction and part. A road transfer has parts 1 to 5, each driven by someone else, with a handover note; a boat leg is
 * always part 1. The date is the unit's arrival (In) or departure (Out) date. Replaced `UnitBoatTrip` and `UnitTransfer`
 * in step 11. See docs/24-transportation/11-multi-leg-transfers.md.
 *
 * By mode:
 * - Boat: a per person leg names its departure (the departure names the route); a private (charter) leg names its
 *   route, or none until staff pick one; an own boat leg has neither. `transport_run_id` null is the date's main sailing.
 * - Road: always a route and a pick-up time; `transport_run_id` null is "no van yet".
 *
 * See docs/24-transportation/02-data-model.md#tables.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_unit_id
 * @property TransportMode $mode
 * @property TransportDirection $direction
 * @property int $part 1 to 5, in travel order. Always 1 on a boat leg.
 * @property TransportChargeType $charge_type
 * @property int|null $transport_route_id
 * @property int|null $transport_departure_id
 * @property int|null $transport_run_id
 * @property string|null $pickup_time `H:i:s`, road only.
 * @property string|null $flight_number
 * @property int|null $bags
 * @property string|null $note
 * @property string|null $handover_note Where and when this part meets the one before it. Road only.
 * @property CarbonImmutable|null $ticked_at When someone ticked that the guests arrived or left.
 * @property int|null $ticked_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'reservation_unit_id', 'mode', 'direction', 'part', 'charge_type', 'transport_route_id', 'transport_departure_id', 'transport_run_id', 'pickup_time', 'flight_number', 'bags', 'note', 'handover_note', 'ticked_at', 'ticked_by'])]
class UnitTransportLeg extends Model
{
    /** @use HasFactory<UnitTransportLegFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'direction' => TransportDirection::class,
            'charge_type' => TransportChargeType::class,
            'part' => 'integer',
            'bags' => 'integer',
            'ticked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ReservationUnit, $this> */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /** @return BelongsTo<TransportRoute, $this> */
    public function transportRoute(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class)->withTrashed();
    }

    /** @return BelongsTo<TransportDeparture, $this> */
    public function boatDeparture(): BelongsTo
    {
        return $this->belongsTo(TransportDeparture::class, 'transport_departure_id');
    }

    /** @return BelongsTo<TransportRun, $this> */
    public function transportRun(): BelongsTo
    {
        return $this->belongsTo(TransportRun::class, 'transport_run_id');
    }

    /** @return HasMany<UnitTransportLegAddOn, $this> The charge add-on rows this leg created. */
    public function addOns(): HasMany
    {
        return $this->hasMany(UnitTransportLegAddOn::class);
    }

    /** @param Builder<self> $query */
    public function scopeOfMode(Builder $query, TransportMode $mode): void
    {
        $query->where('unit_transport_legs.mode', $mode->value);
    }
}
