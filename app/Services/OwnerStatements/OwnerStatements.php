<?php

namespace App\Services\OwnerStatements;

use App\Models\OwnerStatement;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class OwnerStatements
{
    private function __construct(private readonly UnitOwnerScope $scope) {}

    public static function forScope(UnitOwnerScope $scope): self
    {
        return new self($scope);
    }

    /** @return Collection<int, OwnerStatement> */
    public function list(): Collection
    {
        return $this->issued()->orderByDesc('month')->get();
    }

    public function find(CarbonImmutable $month): ?OwnerStatement
    {
        return $this->issued()->forMonth($month)->first();
    }

    /** @return Builder<OwnerStatement> */
    private function issued(): Builder
    {
        return OwnerStatement::query()
            ->select([
                'id', 'property_id', 'unit_owner_id', 'month', 'revision', 'status', 'revenue_base',
                'total_revenue', 'total_costs', 'total_net', 'owner_amount', 'currency', 'snapshot', 'issued_at',
            ])
            ->where('property_id', $this->scope->propertyId())
            ->where('unit_owner_id', $this->scope->owner()->id)
            ->issued();
    }
}
