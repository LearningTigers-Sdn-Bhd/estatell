<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UnitTransferAddOnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Links a transfer to the charge add-on rows it created. It has no `property_id`: the transfer and the add-on scope it.
 *
 * @property int $id
 * @property int $unit_transport_leg_id
 * @property int $unit_add_on_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['unit_transport_leg_id', 'unit_add_on_id'])]
class UnitTransferAddOn extends Model
{
    /** @use HasFactory<UnitTransferAddOnFactory> */
    use HasFactory;

    protected $table = 'unit_transport_leg_add_ons';

    /** @return BelongsTo<UnitTransfer, $this> */
    public function unitTransfer(): BelongsTo
    {
        return $this->belongsTo(UnitTransfer::class, 'unit_transport_leg_id');
    }

    /** @return BelongsTo<UnitAddOn, $this> */
    public function unitAddOn(): BelongsTo
    {
        return $this->belongsTo(UnitAddOn::class);
    }
}
