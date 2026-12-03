<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PackageExternalLegFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A third-party hotel stay of a package booking: an itinerary row only, with no rooms, price or occupancy.
 * See docs/09-packages/04-cross-property-packages.md.
 *
 * @property int $id
 * @property int $property_id The selling lodge
 * @property int $selling_reservation_id
 * @property int $leg_order
 * @property string $hotel_name
 * @property CarbonImmutable $arrival_date
 * @property CarbonImmutable $departure_date
 * @property string|null $confirmation_number
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['leg_order', 'hotel_name', 'arrival_date', 'departure_date', 'confirmation_number', 'notes'])]
class PackageExternalLeg extends Model
{
    /** @use HasFactory<PackageExternalLegFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'leg_order' => 'integer',
            'arrival_date' => 'date',
            'departure_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function sellingReservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'selling_reservation_id');
    }
}
