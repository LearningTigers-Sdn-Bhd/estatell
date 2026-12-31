<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UnitExtraBedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One extra bed in one room stay, from its first night up to, not including, `ends_on`. Two beds in a room are two
 * rows. It has no `property_id`: the unit scopes it. Its nightly charges are add-on rows (`addOns`).
 * See docs/39-extra-beds/01-overview.md.
 *
 * @property int $id
 * @property int $reservation_unit_id
 * @property int $extra_bed_id
 * @property int|null $unit_guest_id Who sleeps on it. Null when not set.
 * @property CarbonImmutable $starts_on The first night.
 * @property CarbonImmutable $ends_on The morning it is taken out.
 * @property string $unit_amount The price per night before tax. 0 is free: no charge rows.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['extra_bed_id', 'unit_guest_id', 'starts_on', 'ends_on', 'unit_amount'])]
class UnitExtraBed extends Model
{
    /** @use HasFactory<UnitExtraBedFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'unit_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ReservationUnit, $this> */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /** @return BelongsTo<ExtraBed, $this> */
    public function extraBed(): BelongsTo
    {
        return $this->belongsTo(ExtraBed::class);
    }

    /** @return BelongsTo<UnitGuest, $this> */
    public function unitGuest(): BelongsTo
    {
        return $this->belongsTo(UnitGuest::class);
    }

    /** @return HasMany<UnitAddOn, $this> */
    public function addOns(): HasMany
    {
        return $this->hasMany(UnitAddOn::class);
    }
}
