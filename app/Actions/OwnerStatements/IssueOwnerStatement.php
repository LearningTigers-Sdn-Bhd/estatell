<?php

namespace App\Actions\OwnerStatements;

use App\Enums\OwnerStatementStatus;
use App\Models\OwnerStatement;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\OwnerStatements\OwnerStatementCalculator;
use App\Services\OwnerStatements\OwnerStatementRows;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class IssueOwnerStatement
{
    public function __construct(
        private readonly CurrentBusinessDate $businessDate,
        private readonly OwnerStatementCalculator $calculator,
    ) {}

    public function __invoke(User $actor, Property $property, UnitOwner $owner, CarbonImmutable $month, int $revision): IssueOwnerStatementResult
    {
        return DB::transaction(function () use ($actor, $property, $owner, $month, $revision): IssueOwnerStatementResult {
            $lockedOwner = $property->unitOwners()->whereKey($owner->id)->lockForUpdate()->first();

            if ($lockedOwner === null) {
                return new IssueOwnerStatementResult(refusal: __('This owner does not belong to the property.'));
            }

            $businessDate = $this->businessDate->date($property);
            if ($businessDate === null || ! OwnerStatementRows::isCompleted($month, $businessDate)) {
                return new IssueOwnerStatementResult(refusal: __('Only completed months can be issued.'));
            }

            $previous = OwnerStatementRows::latestIssued($property, $lockedOwner, $month);
            if ($revision !== ($previous->revision ?? 0)) {
                return new IssueOwnerStatementResult(refusal: __('This statement has changed. Refresh the page and try again.'));
            }

            if ($revision >= 32767) {
                return new IssueOwnerStatementResult(refusal: __('This statement has reached its revision limit.'));
            }

            $scope = UnitOwnerScope::forOwner($lockedOwner);
            if (OwnerStatementRows::monthContracts($scope, $month)->isEmpty()) {
                return new IssueOwnerStatementResult(refusal: __('This owner held no units in this month.'));
            }

            $figures = $this->calculator->statement($scope, $month, withBookings: true);
            $currency = $property->settings()->firstOrFail()->currency->getCurrencyCode();
            $issuedAt = $businessDate->setTimeFrom(now());

            $previous?->update(['status' => OwnerStatementStatus::Superseded, 'superseded_at' => $issuedAt]);

            $statement = OwnerStatement::query()->create([
                'property_id' => $property->id,
                'unit_owner_id' => $lockedOwner->id,
                'month' => $month->startOfMonth()->toDateString(),
                'revision' => $revision + 1,
                'status' => OwnerStatementStatus::Issued,
                'revenue_base' => $figures->revenueBase,
                'total_revenue' => $figures->revenue,
                'total_costs' => $figures->costs,
                'total_net' => $figures->net,
                'owner_amount' => $figures->ownerAmount,
                'operator_amount' => $figures->operatorAmount,
                'currency' => $currency,
                'snapshot' => OwnerStatementRows::snapshot($property, $lockedOwner, $figures, $currency),
                'issued_at' => $issuedAt,
                'issued_by' => $actor->id,
            ]);

            $reissued = $previous !== null;
            activity()->performedOn($statement)->causedBy($actor)
                ->event($reissued ? 'owner-statement.reissued' : 'owner-statement.issued')
                ->withProperties(['property_id' => $property->id, 'unit_owner_id' => $lockedOwner->id, 'month' => $month->format('Y-m'), 'revision' => $statement->revision])
                ->log($reissued ? __('Owner statement reissued') : __('Owner statement issued'));

            return new IssueOwnerStatementResult(statement: $statement);
        });
    }
}
