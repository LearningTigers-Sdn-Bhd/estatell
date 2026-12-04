<?php

namespace App\Models;

use App\Enums\OwnerPaymentMethod;
use App\Enums\OwnerPaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The operator's payment of one owner's statement for one month. One row per owner and month, so a reissued
 * statement keeps its payment. `bank_snapshot` is the owner's bank at the time it was paid (number masked).
 * See docs/37-owner-statements/07-owner-payments.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property CarbonImmutable $month
 * @property OwnerPaymentStatus $status
 * @property string|null $amount
 * @property CarbonImmutable|null $paid_on
 * @property OwnerPaymentMethod|null $method
 * @property string|null $reference
 * @property string|null $note
 * @property array{bank_name: string, account_name: string, account_number: string|null}|null $bank_snapshot
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'unit_owner_id', 'month', 'status', 'amount', 'paid_on', 'method', 'reference', 'note', 'bank_snapshot', 'recorded_by'])]
class OwnerPayment extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'status' => OwnerPaymentStatus::class,
            'amount' => 'decimal:2',
            'paid_on' => 'immutable_date',
            'method' => OwnerPaymentMethod::class,
            'bank_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<UnitOwner, $this> */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
