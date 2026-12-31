<?php

namespace App\Data\CityLedger;

use App\Models\Company;
use Spatie\LaravelData\Data;

/**
 * A company to pick on the booking form or the Edit booking details Sheet.
 */
class CompanyOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $marketLabel = null,
        public bool $paysCollectedTaxes = false,
    ) {}

    public static function fromModel(Company $company): self
    {
        return new self($company->id, $company->name, $company->market?->label(), $company->pays_collected_taxes);
    }
}
