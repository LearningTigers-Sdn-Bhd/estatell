<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The stays of one booking across lodges. `id` is the `package_group_id` its `package_stays` share. `property_id` is the
 * trip lodge, the lodge the trip was booked from; `lead_reservation_id` is its reservation. `invoice_number` is the one
 * trip invoice's number from the trip lodge, kept when it is reopened; `invoiced_at` is set while it is issued. See
 * docs/09-packages/04-cross-property-packages.md#trips.
 *
 * @property string $id
 * @property int $property_id
 * @property int $lead_reservation_id
 * @property string|null $invoice_number
 * @property CarbonImmutable|null $invoiced_at
 * @property int|null $invoiced_by
 * @property int|null $ar_invoice_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['id', 'property_id', 'lead_reservation_id', 'invoice_number', 'invoiced_at', 'invoiced_by', 'ar_invoice_id'])]
class Trip extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'invoiced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function leadReservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'lead_reservation_id');
    }

    /**
     * The user who issued the trip invoice.
     *
     * @return BelongsTo<User, $this>
     */
    public function invoicer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invoiced_by');
    }

    /**
     * @return HasMany<PackageStay, $this>
     */
    public function stays(): HasMany
    {
        return $this->hasMany(PackageStay::class, 'package_group_id');
    }

    /**
     * The day trips of the trip: tours at a lodge where the guest does not stay, each an event with its own folio.
     *
     * @return HasMany<Event, $this>
     */
    public function dayTrips(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
