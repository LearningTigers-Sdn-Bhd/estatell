<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransportCrewMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person who runs the boats or drives the vans: own staff, or a subcontractor's when `works_for` names one. A name,
 * not a staff user. Turned off, or soft deleted (see docs/soft-delete.md); old trips keep the name either way.
 * See docs/24-transportation/02-data-model.md#tables.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $works_for
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Pivot&object{in_charge: bool} $pivot The crew row when loaded through TransportDeparture::crew() or TransportRun::crew().
 */
#[Fillable(['name', 'phone', 'works_for', 'active'])]
class TransportCrewMember extends Model
{
    /** @use HasFactory<TransportCrewMemberFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'transport_crew';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
