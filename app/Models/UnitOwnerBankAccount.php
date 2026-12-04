<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ParagonIE\CipherSweet\EncryptedRow;
use Spatie\LaravelCipherSweet\Concerns\UsesCipherSweet;
use Spatie\LaravelCipherSweet\Contracts\CipherSweetEncrypted;

/**
 * Where an owner wants to be paid. One per owner, edited by the owner or the operator; every edit is in the activity
 * log. The account number is stored encrypted. See docs/37-owner-statements/07-owner-payments.md.
 *
 * @property int $id
 * @property int $property_id
 * @property int $unit_owner_id
 * @property string $bank_name
 * @property string $account_name
 * @property string $account_number
 * @property string|null $swift_code
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['property_id', 'unit_owner_id', 'bank_name', 'account_name', 'account_number', 'swift_code', 'updated_by'])]
class UnitOwnerBankAccount extends Model implements CipherSweetEncrypted
{
    use UsesCipherSweet;

    public static function configureCipherSweet(EncryptedRow $encryptedRow): void
    {
        $encryptedRow->addTextField('account_number');
    }

    /** The number for logs and snapshots: only the last four characters. */
    public static function mask(?string $number): ?string
    {
        return $number === null ? null : '••••'.substr($number, -4);
    }

    /** @return BelongsTo<UnitOwner, $this> */
    public function unitOwner(): BelongsTo
    {
        return $this->belongsTo(UnitOwner::class);
    }
}
