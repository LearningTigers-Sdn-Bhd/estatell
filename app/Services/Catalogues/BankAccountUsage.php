<?php

namespace App\Services\Catalogues;

use App\Enums\PaymentProofStatus;
use App\Models\PaymentProof;
use App\Models\Property;
use App\Models\PropertyBankAccount;

/**
 * Reads which bank accounts have Submitted proofs (sent by a company, not yet accepted or rejected). Such a proof
 * blocks Delete. See docs/06-catalogues/07-bank-accounts.md.
 */
class BankAccountUsage
{
    /**
     * Submitted proofs per account, keyed by bank account id. An account with none is not in the list.
     *
     * @return array<int, int>
     */
    public function openProofCounts(Property $property): array
    {
        return PaymentProof::query()
            ->where('property_id', $property->id)
            ->whereNotNull('bank_account_id')
            ->where('status', PaymentProofStatus::Submitted)
            ->selectRaw('bank_account_id, count(*) as proofs')
            ->groupBy('bank_account_id')
            ->pluck('proofs', 'bank_account_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function hasOpenProof(PropertyBankAccount $bankAccount): bool
    {
        return PaymentProof::query()
            ->where('bank_account_id', $bankAccount->id)
            ->where('status', PaymentProofStatus::Submitted)
            ->exists();
    }
}
