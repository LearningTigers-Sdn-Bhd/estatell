<?php

namespace App\Models;

use App\Enums\StayType;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ReservationUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One sellable room or bed in a reservation, with its own dates, plan, occupants and status.
 * `property_id` repeats the reservation's property so availability and audit queries need no join.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $property_id
 * @property int $room_type_id
 * @property int|null $whole_room_id The dorm a whole-dorm booking buys out, on each of its bed units
 * @property int $rate_plan_id
 * @property CarbonImmutable $arrival_date
 * @property CarbonImmutable $departure_date
 * @property string $arrival_time `H:i:s`, the expected arrival
 * @property string $departure_time `H:i:s`, the expected departure
 * @property int $adults
 * @property int $children
 * @property UnitStatus $status
 * @property StayType $stay_type
 * @property int|null $discount_id
 * @property bool $late_arrival_expected
 * @property bool $no_post Staff blocked room charges on this stay (cash only), so POS cannot post to it.
 * @property string|null $notes Notes of this unit alone. The whole booking's are on the reservation.
 * @property CarbonImmutable|null $checked_in_at
 * @property CarbonImmutable|null $welcome_sent_at
 * @property CarbonImmutable|null $checked_out_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read int $unposted_add_ons_count Set by withCount('addOns as unposted_add_ons_count').
 */
#[Fillable([
    'room_type_id', 'rate_plan_id', 'arrival_date', 'departure_date', 'arrival_time', 'departure_time', 'adults', 'children', 'discount_id',
    'late_arrival_expected',
])]
class ReservationUnit extends Model
{
    /** @use HasFactory<ReservationUnitFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'arrival_date' => 'date',
            'departure_date' => 'date',
            'status' => UnitStatus::class,
            'stay_type' => StayType::class,
            'late_arrival_expected' => 'boolean',
            'no_post' => 'boolean',
            'checked_in_at' => 'datetime',
            'welcome_sent_at' => 'datetime',
            'checked_out_at' => 'datetime',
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
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function wholeRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'whole_room_id');
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * @return BelongsTo<Discount, $this>
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * @return HasMany<DoorPasscode, $this>
     */
    public function doorPasscodes(): HasMany
    {
        return $this->hasMany(DoorPasscode::class);
    }

    /**
     * @return HasMany<DoorCard, $this>
     */
    public function doorCards(): HasMany
    {
        return $this->hasMany(DoorCard::class);
    }

    /**
     * @return HasMany<UnitNight, $this>
     */
    public function nights(): HasMany
    {
        return $this->hasMany(UnitNight::class);
    }

    /**
     * The room, hours and price of a day use unit. An overnight unit has none.
     *
     * @return HasOne<UnitDayUse, $this>
     */
    public function dayUse(): HasOne
    {
        return $this->hasOne(UnitDayUse::class);
    }

    /**
     * @return HasMany<UnitGuest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(UnitGuest::class);
    }

    /**
     * @return HasMany<ReservationUnitChild, $this>
     */
    public function childAges(): HasMany
    {
        return $this->hasMany(ReservationUnitChild::class);
    }

    /** @return HasMany<UnitTransportLeg, $this> Every leg, both modes. */
    public function transportLegs(): HasMany
    {
        return $this->hasMany(UnitTransportLeg::class);
    }

    /** @return HasMany<UnitTransportLeg, $this> The boat legs, at most one per direction. */
    public function boatTrips(): HasMany
    {
        return $this->hasMany(UnitTransportLeg::class)->where('unit_transport_legs.mode', TransportMode::Boat->value);
    }

    /** @return HasMany<UnitTransportLeg, $this> The road legs: per direction one transfer, or its parts from the first. */
    public function transfers(): HasMany
    {
        return $this->hasMany(UnitTransportLeg::class)->where('unit_transport_legs.mode', TransportMode::Road->value)->orderBy('unit_transport_legs.part');
    }

    /**
     * @return HasMany<UnitExtraBed, $this>
     */
    public function extraBeds(): HasMany
    {
        return $this->hasMany(UnitExtraBed::class);
    }

    /**
     * @return HasMany<UnitAddOn, $this>
     */
    public function addOns(): HasMany
    {
        return $this->hasMany(UnitAddOn::class);
    }

    /**
     * The remarks of this unit alone. The whole booking's are on the reservation.
     *
     * @return HasMany<ReservationUnitRemark, $this>
     */
    public function remarks(): HasMany
    {
        return $this->hasMany(ReservationUnitRemark::class);
    }

    /**
     * @return HasMany<ReservationUnitTaxWaiver, $this>
     */
    public function taxWaivers(): HasMany
    {
        return $this->hasMany(ReservationUnitTaxWaiver::class);
    }
}
