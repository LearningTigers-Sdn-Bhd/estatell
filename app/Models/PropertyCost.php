<?php

namespace App\Models;

use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PropertyCostCategory;
use Carbon\CarbonImmutable;
use Database\Factories\PropertyCostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property PropertyCostCategory $category
 * @property string $amount
 * @property CostRecurrence $recurrence
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property CostScope $scope
 * @property CostAllocation $allocation
 * @property string|null $notes
 * @property int|null $created_by
 * @property CarbonImmutable|null $archived_at
 */
#[Fillable(['property_id', 'name', 'category', 'amount', 'recurrence', 'starts_on', 'ends_on', 'scope', 'allocation', 'notes', 'created_by', 'archived_at'])]
class PropertyCost extends Model
{
    /** @use HasFactory<PropertyCostFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'category' => PropertyCostCategory::class,
            'amount' => 'decimal:2',
            'recurrence' => CostRecurrence::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'scope' => CostScope::class,
            'allocation' => CostAllocation::class,
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsToMany<Room, $this> */
    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'property_cost_rooms')->withPivot('property_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param Builder<PropertyCost> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @param Builder<PropertyCost> $query */
    public function scopeAppliesToMonth(Builder $query, CarbonImmutable $month): void
    {
        $firstDay = $month->startOfMonth()->toDateString();
        $lastDay = $month->endOfMonth()->toDateString();

        $query->active()->where('starts_on', '<=', $lastDay)
            ->where(function (Builder $costs) use ($firstDay): void {
                $costs->where(fn (Builder $once) => $once->where('recurrence', CostRecurrence::Once)->where('starts_on', '>=', $firstDay))
                    ->orWhere(fn (Builder $monthly) => $monthly->where('recurrence', CostRecurrence::Monthly)
                        ->where(fn (Builder $ends) => $ends->whereNull('ends_on')->orWhere('ends_on', '>=', $firstDay)));
            });
    }
}
