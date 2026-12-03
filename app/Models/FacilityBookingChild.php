<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The age of one child on a tour (a facility booking of a day package). The tour's price was read with these ages.
 *
 * @property int $id
 * @property int $facility_booking_id
 * @property int $age
 */
#[Fillable(['age'])]
class FacilityBookingChild extends Model
{
    /**
     * @return BelongsTo<FacilityBooking, $this>
     */
    public function facilityBooking(): BelongsTo
    {
        return $this->belongsTo(FacilityBooking::class);
    }
}
