<?php

namespace App\Models;

use App\Enums\TransportMode;
use Carbon\CarbonImmutable;
use Database\Factories\TransportVehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A boat or van of the property, picked for a run. Never deleted; turned off instead.
 * See docs/24-transportation/07-transportation.md#data-model.
 *
 * @property int $id
 * @property int $property_id
 * @property TransportMode $mode
 * @property string $name
 * @property string|null $registration
 * @property int|null $seats
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['mode', 'name', 'registration', 'seats', 'active'])]
class TransportVehicle extends Model
{
    /** @use HasFactory<TransportVehicleFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mode' => TransportMode::class, 'seats' => 'integer', 'active' => 'boolean'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @param Builder<TransportVehicle> $query */
    public function scopeOfMode(Builder $query, TransportMode $mode): void
    {
        $query->where('mode', $mode->value);
    }
}
