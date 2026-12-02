<?php

namespace App\Services\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;

class OwnerStatementCalculator
{
    public function statement(UnitOwnerScope $scope, CarbonImmutable $month): OwnerStatementFigures
    {
        return new OwnerStatementFigures(
            month: $month->startOfMonth(),
            revenueBase: OwnerRevenueBase::BeforeOta,
            lines: [],
            revenue: '0.00',
            costs: '0.00',
            net: '0.00',
            ownerAmount: '0.00',
            operatorAmount: '0.00',
        );
    }

    /** @return list<OwnerStatementFigures> */
    public function forecast(UnitOwnerScope $scope, CarbonImmutable $from, int $months): array
    {
        $forecast = [];
        $firstMonth = $from->startOfMonth();

        for ($offset = 0; $offset < $months; $offset++) {
            $forecast[] = $this->statement($scope, $firstMonth->addMonths($offset));
        }

        return $forecast;
    }
}
