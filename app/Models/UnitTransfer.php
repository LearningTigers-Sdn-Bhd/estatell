<?php

namespace App\Models;

use App\Enums\TransferMode;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use Carbon\CarbonImmutable;
use Database\Factories\UnitTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How one unit travels in or out by road. One row per unit and direction; the date is the unit's arrival (In) or
 * departure (Out) date. See docs/24-transportation/06-land-transfers.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_unit_id
 * @property TransportDirection $direction
 * @property TransportMode $mode Always road: boat trips are the boat legs of the same table.
 * @property TransferMode $charge_type
 * @property int $transport_route_id
 * @property string $pickup_time `H:i:s`
 * @property string|null $flight_number
 * @property int|null $bags
 * @property string|null $note
 * @property int|null $transport_run_id The van run: its vehicle and driver. Null when neither is set.
 * @property CarbonImmutable|null $ticked_at When someone ticked on the Transfers page that the guests arrived or left.
 * @property int|null $ticked_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'reservation_unit_id', 'direction', 'charge_type', 'transport_route_id', 'pickup_time', 'flight_number', 'bags', 'note', 'transport_run_id'])]
class UnitTransfer extends Model
{
    /** @use HasFactory<UnitTransferFactory> */
    use HasFactory;

    protected $table = 'unit_transport_legs';

    /** @var array<string, string> */
    protected $attributes = ['mode' => 'road'];

    /** Every query reads road legs only: boat trips share the table as boat legs. */
    protected static function booted(): void
    {
        static::addGlobalScope('mode', fn (Builder $query) => $query->where('unit_transport_legs.mode', TransportMode::Road->value));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['direction' => TransportDirection::class, 'mode' => TransportMode::class, 'charge_type' => TransferMode::class, 'ticked_at' => 'datetime'];
    }

    /** @return BelongsTo<ReservationUnit, $this> */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /** @return BelongsTo<TransportRoute, $this> */
    public function transportRoute(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class);
    }

    /** @return BelongsTo<TransportRun, $this> The van run, which holds the vehicle and the driver (in charge). */
    public function transportRun(): BelongsTo
    {
        return $this->belongsTo(TransportRun::class);
    }

    /** @return HasMany<UnitTransferAddOn, $this> The charge add-on rows this transfer created. */
    public function addOns(): HasMany
    {
        return $this->hasMany(UnitTransferAddOn::class, 'unit_transport_leg_id');
    }
}
