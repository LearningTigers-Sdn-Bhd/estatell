<?php

namespace App\Models;

use App\Enums\OwnerRevenueBase;
use App\Enums\OwnerStatementStatus;
use Carbon\CarbonImmutable;
use Database\Factories\OwnerStatementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property CarbonImmutable $month
 * @property int $revision
 * @property OwnerStatementStatus $status
 * @property OwnerRevenueBase $revenue_base
 * @property string $total_revenue
 * @property string $total_costs
 * @property string $total_net
 * @property string $owner_amount
 * @property string $operator_amount
 * @property string $currency
 * @property array<string, mixed> $snapshot
 * @property CarbonImmutable $issued_at
 * @property int|null $issued_by
 * @property CarbonImmutable|null $superseded_at
 */
#[Fillable([
    'property_id', 'unit_owner_id', 'month', 'revision', 'status', 'revenue_base', 'total_revenue', 'total_costs',
    'total_net', 'owner_amount', 'operator_amount', 'currency', 'snapshot', 'issued_at', 'issued_by', 'superseded_at',
])]
class OwnerStatement extends Model
{
    /** @use HasFactory<OwnerStatementFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'month' => 'date',
            'revision' => 'integer',
            'status' => OwnerStatementStatus::class,
            'revenue_base' => OwnerRevenueBase::class,
            'total_revenue' => 'decimal:2',
            'total_costs' => 'decimal:2',
            'total_net' => 'decimal:2',
            'owner_amount' => 'decimal:2',
            'operator_amount' => 'decimal:2',
            'snapshot' => 'array',
            'issued_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<UnitOwner, $this> */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @param Builder<OwnerStatement> $query */
    public function scopeIssued(Builder $query): void
    {
        $query->where('status', OwnerStatementStatus::Issued);
    }

    /** @param Builder<OwnerStatement> $query */
    public function scopeForMonth(Builder $query, CarbonImmutable $month): void
    {
        $query->where('month', $month->startOfMonth()->toDateString());
    }
}
