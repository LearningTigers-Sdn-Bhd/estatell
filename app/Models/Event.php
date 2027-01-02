<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\FacilityKind;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bill for people who are not staying: a wedding dinner, a meeting, a walk-in lunch. It has one folio, made with
 * the event, and one payer, a guest or a company. See docs/33-facilities/03-events-and-event-folios.md.
 *
 * @property int $id
 * @property int $property_id
 * @property string $number
 * @property string $name
 * @property int|null $payer_guest_id
 * @property int|null $payer_company_id
 * @property string|null $trip_id The trip this event is a day trip of.
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property EventStatus $status
 * @property string|null $notes
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['number', 'name', 'payer_guest_id', 'payer_company_id', 'starts_on', 'ends_on', 'status', 'notes', 'cancelled_at', 'cancelled_by'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => EventStatus::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Guest, $this> */
    public function payerGuest(): BelongsTo
    {
        return $this->belongsTo(Guest::class, 'payer_guest_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function payerCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'payer_company_id');
    }

    /**
     * The trip this event is a day trip of. See docs/09-packages/04-cross-property-packages.md#day-trips.
     *
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** @return HasMany<Folio, $this> */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class);
    }

    /** @return HasMany<FacilityBooking, $this> */
    public function facilityBookings(): HasMany
    {
        return $this->hasMany(FacilityBooking::class);
    }

    /**
     * Events with at least one booking of this kind. Cancelled bookings count, so cancelling the only tour does not
     * move the event out of its tab while its folio still needs a refund.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeWithBookingKind(Builder $query, FacilityKind $kind): void
    {
        $query->whereHas('facilityBookings', fn (Builder $booking) => $booking->whereHas('facility', fn (Builder $facility) => $facility->where('kind', $kind)));
    }
}
