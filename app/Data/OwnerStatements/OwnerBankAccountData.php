<?php

namespace App\Data\OwnerStatements;

use App\Models\UnitOwnerBankAccount;
use Spatie\LaravelData\Data;

class OwnerBankAccountData extends Data
{
    public function __construct(
        public string $bankName,
        public string $accountName,
        public string $accountNumber,
        public ?string $swiftCode,
        public string $updatedAt,
    ) {}

    public static function fromModel(UnitOwnerBankAccount $account): self
    {
        return new self($account->bank_name, $account->account_name, $account->account_number, $account->swift_code, $account->updated_at->toIso8601String());
    }
}
