<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UnitTransportLegAddOnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Links a leg to the charge add-on rows it created. A fare with child prices writes several rows, so the link is a
 * table. Removing the add-on or the leg removes the link. It has no `property_id`: the leg and the add-on scope it.
 *
 * @property int $id
 * @property int $unit_transport_leg_id
 * @property int $unit_add_on_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['unit_transport_leg_id', 'unit_add_on_id'])]
class UnitTransportLegAddOn extends Model
{
    /** @use HasFactory<UnitTransportLegAddOnFactory> */
    use HasFactory;

    /** @return BelongsTo<UnitTransportLeg, $this> */
    public function unitTransportLeg(): BelongsTo
    {
        return $this->belongsTo(UnitTransportLeg::class);
    }

    /** @return BelongsTo<UnitAddOn, $this> */
    public function unitAddOn(): BelongsTo
    {
        return $this->belongsTo(UnitAddOn::class);
    }
}
