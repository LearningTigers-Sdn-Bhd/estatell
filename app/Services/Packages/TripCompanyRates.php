<?php

namespace App\Services\Packages;

use App\Enums\CompanyAccess;
use App\Enums\CompanyStatus;
use App\Enums\EventStatus;
use App\Enums\UnitStatus;
use App\Models\Company;
use App\Models\FacilityBooking;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Trip;
use App\Services\Rates\CompanyRateAccess;
use Illuminate\Support\Collection;

/**
 * Which rates the company of a trip may use at the other lodges of the trip. A company belongs to one lodge, so the same
 * agent has a record at each lodge that knows it, and a plan's "Only these companies" lists that lodge's own record.
 * The rate is checked with that record; the trip lodge still bills the agent. Reads only.
 * See docs/09-packages/04-cross-property-packages.md#agent-rates-at-another-lodge.
 */
class TripCompanyRates
{
    public function __construct(private CompanyRateAccess $companyRateAccess) {}

    /**
     * The company to check a plan of `$lodge` with (`CompanyRateAccess`), or null for no company: the company itself at
     * the trip lodge; its record at another lodge; the company itself when that lodge has no record of it, which opens
     * its All companies plans only; null when that lodge suspended it.
     */
    public function companyIdAt(Property $tripLodge, Property $lodge, ?int $companyId): ?int
    {
        if ($companyId === null || $lodge->id === $tripLodge->id) {
            return $companyId;
        }

        $company = Company::query()->where('property_id', $tripLodge->id)->find($companyId);

        return $company === null ? null : $this->at($company, $this->companies($lodge))?->id;
    }

    /**
     * The company of `$lodge` to check rates with for each Active company of the trip lodge, by the trip lodge's company
     * id. A company that lodge suspended is left out.
     *
     * @return array<int, Company>
     */
    public function companiesAt(Property $tripLodge, Property $lodge): array
    {
        $companies = $this->companies($tripLodge)->where('status', CompanyStatus::Active);

        if ($lodge->id !== $tripLodge->id && $companies->isNotEmpty()) {
            $records = $this->companies($lodge);
            $companies = $companies->map(fn (Company $company): ?Company => $this->at($company, $records))->filter();
        }

        return $companies->all();
    }

    /**
     * The trip lodge's company ids that may use the plan at the front desk; null when it is open to everyone.
     *
     * @param  array<int, Company>  $companiesAt  From `companiesAt()` for the plan's lodge.
     * @return list<int>|null
     */
    public function openTo(RatePlan $plan, array $companiesAt): ?array
    {
        return $plan->company_access === CompanyAccess::Everyone
            ? null
            : array_keys(array_filter($companiesAt, fn (Company $company): bool => $this->companyRateAccess->deskAllowsCompany($plan, $company)));
    }

    /**
     * Whether a live stay or day trip at another lodge uses a rate the new company of the trip may not use. Its price came
     * from the old company, so the change is refused, as for the reservation's own units.
     */
    public function conflicts(Reservation $lead, ?int $companyId): bool
    {
        $trip = Trip::query()->with('property')->where('lead_reservation_id', $lead->id)->first();

        if ($trip === null) {
            return false;
        }

        $plans = ReservationUnit::query()
            ->whereIn('reservation_id', PackageStay::query()->where('package_group_id', $trip->id)->where('reservation_id', '<>', $lead->id)->select('reservation_id'))
            ->whereHas('reservation', fn ($reservations) => $reservations->whereNull('company_id'))
            ->whereNotIn('status', [UnitStatus::Cancelled, UnitStatus::NoShow])
            ->with('ratePlan.property')
            ->get()
            ->map(fn (ReservationUnit $unit): RatePlan => $unit->ratePlan)
            ->concat(FacilityBooking::query()
                ->live()
                ->whereNotNull('tour_rate_plan_id')
                ->whereHas('event', fn ($events) => $events->where('trip_id', $trip->id)->whereNull('payer_company_id')->where('status', '<>', EventStatus::Cancelled))
                ->with('tourRatePlan.property')
                ->get()
                ->map(fn (FacilityBooking $booking): ?RatePlan => $booking->tourRatePlan))
            ->filter(fn (?RatePlan $plan): bool => $plan !== null && $plan->company_access !== CompanyAccess::Everyone)
            ->unique('id');

        return $plans->contains(fn (RatePlan $plan): bool => ! $this->companyRateAccess->usableBy($plan, $this->companyIdAt($trip->property, $plan->property, $companyId)));
    }

    /** @return Collection<int, Company> */
    private function companies(Property $lodge): Collection
    {
        return Company::query()->where('property_id', $lodge->id)->orderBy('id')->get(['id', 'property_id', 'name', 'brn', 'tin', 'market', 'status'])->keyBy('id');
    }

    /**
     * The same business in another lodge's records: the same TIN or business registration number, else the same name
     * (unique in a lodge) with no number that differs. Without one, the company itself. Null when the record is Suspended.
     *
     * @param  Collection<int, Company>  $records
     */
    private function at(Company $company, Collection $records): ?Company
    {
        $record = $records->first(fn (Company $one): bool => $this->sameNumber($company->tin, $one->tin) === true || $this->sameNumber($company->brn, $one->brn) === true)
            ?? $records->first(fn (Company $one): bool => $this->normal($company->name) === $this->normal($one->name)
                && $this->sameNumber($company->tin, $one->tin) !== false
                && $this->sameNumber($company->brn, $one->brn) !== false);

        return match (true) {
            $record === null => $company,
            $record->status === CompanyStatus::Active => $record,
            default => null,
        };
    }

    /**
     * Whether two registration numbers are the same, or null when one of them is not set.
     */
    private function sameNumber(?string $one, ?string $other): ?bool
    {
        $one = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $one));
        $other = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $other));

        return $one === '' || $other === '' ? null : $one === $other;
    }

    private function normal(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($name)));
    }
}
