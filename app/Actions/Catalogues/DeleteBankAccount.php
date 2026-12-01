<?php

namespace App\Actions\Catalogues;

use App\Models\PropertyBankAccount;
use App\Models\User;
use App\Services\Catalogues\BankAccountUsage;
use Illuminate\Support\Facades\DB;

class DeleteBankAccount
{
    public function __construct(private BankAccountUsage $usage) {}

    /**
     * Soft delete a bank account. It leaves Settings, the portal and documents; the proofs that name it keep it, and its
     * number is free again. Logs `bank_account.deleted`. See docs/soft-delete.md.
     *
     * Returns false, without writing or logging, while a Submitted proof (one staff have not accepted or rejected yet)
     * names it.
     */
    public function __invoke(User $actor, PropertyBankAccount $bankAccount): bool
    {
        return DB::transaction(function () use ($actor, $bankAccount): bool {
            $bankAccount = PropertyBankAccount::query()->lockForUpdate()->findOrFail($bankAccount->id);

            if ($this->usage->hasOpenProof($bankAccount)) {
                return false;
            }

            $bankAccount->delete();

            activity()
                ->performedOn($bankAccount)
                ->causedBy($actor)
                ->event('bank_account.deleted')
                ->withProperties(['property_id' => $bankAccount->property_id, 'bank_name' => $bankAccount->bank_name])
                ->log('Bank account deleted');

            return true;
        });
    }
}
