<?php

namespace App\Models;

use App\Enums\PackageStayRole;
use Carbon\CarbonImmutable;
use Database\Factories\PackageStayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One reservation of a cross-property package booking. Every reservation of one booking shares `package_group_id`;
 * the seller's own row points at itself. See docs/09-packages/04-cross-property-packages.md.
 *
 * @property int $id
 * @property string $package_group_id
 * @property int $selling_reservation_id
 * @property int $selling_property_id
 * @property int $reservation_id
 * @property int $property_id
 * @property PackageStayRole $role
 * @property int $leg_order
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['package_group_id', 'selling_reservation_id', 'selling_property_id', 'reservation_id', 'property_id', 'role', 'leg_order'])]
class PackageStay extends Model
{
    /** @use HasFactory<PackageStayFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'role' => PackageStayRole::class,
            'leg_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function sellingReservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'selling_reservation_id');
    }

    /**
     * The units of the linked reservation, for its stay dates.
     *
     * @return HasMany<ReservationUnit, $this>
     */
    public function reservationUnits(): HasMany
    {
        return $this->hasMany(ReservationUnit::class, 'reservation_id', 'reservation_id');
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
