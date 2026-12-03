<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RatePlanActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An activity a rate plan suggests on the booking form: a facility on a stay day (`day_offset` 0 is the arrival day),
 * with an optional session. It only pre-fills the form. See docs/09-packages/03-package-activities.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $rate_plan_id
 * @property int $facility_id
 * @property int|null $facility_session_id
 * @property int $day_offset
 * @property bool $is_default_selected
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['facility_id', 'facility_session_id', 'day_offset', 'is_default_selected', 'position'])]
class RatePlanActivity extends Model
{
    /** @use HasFactory<RatePlanActivityFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'day_offset' => 'integer',
            'is_default_selected' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * @return BelongsTo<Facility, $this>
     */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /**
     * @return BelongsTo<FacilitySession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(FacilitySession::class, 'facility_session_id');
    }
}
