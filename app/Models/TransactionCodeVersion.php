<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TransactionCodeVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The code and name a transaction code had from `effective_from` (a business date) on, until its next version.
 *
 * @property int $id
 * @property int $property_id
 * @property int $transaction_code_id
 * @property string $code
 * @property string $name
 * @property CarbonImmutable $effective_from
 * @property int|null $changed_by_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'transaction_code_id', 'code', 'name', 'effective_from', 'changed_by_id'])]
class TransactionCodeVersion extends Model
{
    /** @use HasFactory<TransactionCodeVersionFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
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

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_id');
    }
}
