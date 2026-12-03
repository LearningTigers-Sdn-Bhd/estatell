<?php

namespace App\Services\Packages;

use App\Models\RatePlan;
use Carbon\CarbonImmutable;

/**
 * How `PackageStayDates` prices the new dates of a package unit: the package's nights by date (the night columns to
 * write) and the dates beyond the package, priced on `extraPlan`. Or a refusal.
 */
final class PackageDatesPlan
{
    /**
     * @param  array<string, array<string, mixed>>  $packageNights
     * @param  list<CarbonImmutable>  $extraDates
     */
    private function __construct(
        public readonly ?string $refusal,
        public readonly array $packageNights = [],
        public readonly array $extraDates = [],
        public readonly ?RatePlan $extraPlan = null,
    ) {}

    /**
     * @param  array<string, array<string, mixed>>  $packageNights
     * @param  list<CarbonImmutable>  $extraDates
     */
    public static function planned(array $packageNights, array $extraDates, ?RatePlan $extraPlan): self
    {
        return new self(null, $packageNights, $extraDates, $extraPlan);
    }

    public static function refused(string $refusal): self
    {
        return new self($refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
