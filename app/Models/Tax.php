<?php

namespace App\Models;

use App\Enums\TaxRateType;
use Carbon\CarbonImmutable;
use Database\Factories\TaxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A property tax rule and its posting identity.
 *
 * @property int $id
 * @property int $property_id
 * @property int $transaction_code_id
 * @property string $name
 * @property string $code
 * @property string|null $lhdn_tax_type `02` Service Tax, `03` Tourism Tax, `06` Not applicable. Null falls back to the tax code.
 * @property TaxRateType $rate_type
 * @property string $rate
 * @property string|null $bed_rate A flat tax's amount for a dorm bed a night: null charges a bed like a room, 0 leaves dorm beds out.
 * @property bool $is_inclusive
 * @property bool $foreign_guests_only
 * @property bool $collect_at_check_in
 * @property bool $can_be_waived
 * @property string|null $registration_number
 * @property bool $enabled
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'transaction_code_id', 'name', 'code', 'lhdn_tax_type', 'rate_type', 'rate', 'bed_rate', 'is_inclusive',
    'foreign_guests_only', 'collect_at_check_in', 'can_be_waived', 'registration_number', 'enabled',
])]
class Tax extends Model
{
    /** @use HasFactory<TaxFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rate_type' => TaxRateType::class,
            'rate' => 'decimal:2',
            'bed_rate' => 'decimal:2',
            'is_inclusive' => 'boolean',
            'foreign_guests_only' => 'boolean',
            'collect_at_check_in' => 'boolean',
            'can_be_waived' => 'boolean',
            'enabled' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<TransactionCode, $this> */
    public function transactionCode(): BelongsTo
    {
        return $this->belongsTo(TransactionCode::class);
    }

    /** @return BelongsToMany<TransactionCode, $this> */
    public function applicableTransactionCodes(): BelongsToMany
    {
        return $this->belongsToMany(TransactionCode::class, 'tax_transaction_code');
    }

    /** @param Builder<Tax> $query */
    public function scopeEnabled(Builder $query): void
    {
        $query->where('enabled', true);
    }

    /**
     * Enabled taxes staff can mark as paid elsewhere (Tax waivers).
     *
     * @param  Builder<Tax>  $query
     */
    public function scopeWaivable(Builder $query): void
    {
        $query->where('enabled', true)->where('can_be_waived', true);
    }
}
