<?php

namespace App\Actions\OwnerStatements;

use App\Enums\OwnerStatementRowStatus;
use App\Models\Property;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\OwnerStatements\OwnerStatementRows;
use Carbon\CarbonImmutable;

class IssueAllOwnerStatements
{
    public function __construct(
        private readonly CurrentBusinessDate $businessDate,
        private readonly OwnerStatementRows $statements,
        private readonly IssueOwnerStatement $issue,
    ) {}

    public function __invoke(User $actor, Property $property, CarbonImmutable $month): IssueAllOwnerStatementsResult
    {
        $businessDate = $this->businessDate->date($property);
        if ($businessDate === null || ! OwnerStatementRows::isCompleted($month, $businessDate)) {
            return new IssueAllOwnerStatementsResult(refusal: __('Only completed months can be issued.'));
        }

        $issued = 0;
        $skipped = 0;
        $refusals = [];
        $owners = $this->statements->owners($property, $month)->keyBy('id');

        foreach ($this->statements->rows($property, $month, $businessDate, $owners) as $row) {
            if ($row->status === OwnerStatementRowStatus::Issued) {
                $skipped++;

                continue;
            }

            $result = ($this->issue)($actor, $property, $owners[$row->unitOwnerId], $month, $row->revision ?? 0);

            if ($result->refusal !== null) {
                $refusals[$row->unitOwnerId] = ['ownerName' => $row->ownerName, 'message' => $result->refusal];
            } else {
                $issued++;
            }
        }

        if ($issued > 0) {
            activity()->performedOn($property)->causedBy($actor)->event('owner-statement.issued-all')
                ->withProperties(['property_id' => $property->id, 'month' => $month->format('Y-m'), 'issued' => $issued, 'skipped' => $skipped, 'refused_owner_ids' => array_keys($refusals)])
                ->log(__('Owner statements issued'));
        }

        return new IssueAllOwnerStatementsResult($issued, $skipped, $refusals);
    }
}
