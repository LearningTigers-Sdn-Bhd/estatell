<?php

namespace App\Data\Rates;

use App\Enums\CompanyAccess;
use App\Enums\CompanyRateMarket;
use App\Models\RatePlan;
use Spatie\LaravelData\Data;

/**
 * The values of the plan editor's Exclusivity tab: who can use the rate, the Front desk and Portal choice for All
 * companies, the market the plan is offered to, and the companies listed for Only these companies.
 */
class RatePlanCompaniesData extends Data
{
    /**
     * @param  list<RatePlanCompanyRowData>  $companies
     */
    public function __construct(
        public CompanyAccess $companyAccess,
        public bool $isDerived,
        public bool $atDesk,
        public bool $inPortal,
        public CompanyRateMarket $companyMarket,
        public array $companies,
    ) {}

    /**
     * Load the plan's `companies.portalLink.user` first.
     */
    public static function fromModel(RatePlan $ratePlan): self
    {
        return new self(
            companyAccess: $ratePlan->company_access,
            isDerived: $ratePlan->parent_rate_plan_id !== null,
            atDesk: $ratePlan->company_at_desk,
            inPortal: $ratePlan->company_in_portal,
            companyMarket: $ratePlan->company_market,
            companies: array_values($ratePlan->companies->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(RatePlanCompanyRowData::fromModel(...))->all()),
        );
    }
}
