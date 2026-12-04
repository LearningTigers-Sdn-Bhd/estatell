<?php

namespace App\Actions\OwnerStatements;

use App\Models\UnitOwner;
use App\Models\UnitOwnerBankAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves where an owner is paid. `$by` says which side edited it, so each side can see who changed it last. A save with
 * no change logs nothing.
 */
class SaveOwnerBankAccount
{
    public const string BY_OWNER = 'owner';

    public const string BY_OPERATOR = 'operator';

    public const array FIELDS = ['bank_name' => 'Bank name', 'account_name' => 'Account name', 'account_number' => 'Account number', 'swift_code' => 'SWIFT code'];

    /** @param array{bank_name: string, account_name: string, account_number: string, swift_code: string|null} $data */
    public function __invoke(User $actor, UnitOwner $owner, array $data, string $by): bool
    {
        return DB::transaction(function () use ($actor, $owner, $data, $by): bool {
            $account = UnitOwnerBankAccount::query()->where('unit_owner_id', $owner->id)->lockForUpdate()->first()
                ?? new UnitOwnerBankAccount(['property_id' => $owner->property_id, 'unit_owner_id' => $owner->id]);

            $changes = [];
            foreach (self::FIELDS as $field => $label) {
                $old = $account->exists ? $account->{$field} : null;
                if ($old !== $data[$field]) {
                    $show = fn (?string $value): ?string => $field === 'account_number' ? UnitOwnerBankAccount::mask($value) : $value;
                    $changes[] = ['field' => __($label), 'from' => $show($old), 'to' => $show($data[$field])];
                }
            }

            if ($changes === []) {
                return false;
            }

            $account->fill([...$data, 'updated_by' => $actor->id])->save();

            activity()->performedOn($owner)->causedBy($actor)->event('unit-owner.bank-account-changed')
                ->withProperties(['by' => $by, 'changes' => $changes])
                ->log(__('Owner bank details changed'));

            return true;
        });
    }
}
