<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Actions\OwnerStatements\IssueAllOwnerStatements;
use App\Actions\OwnerStatements\IssueOwnerStatement;
use App\Enums\OwnerPaymentMethod;
use App\Enums\OwnerPaymentStatus;
use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerStatements\IssueOwnerStatementRequest;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\OwnerStatements\OwnerPayouts;
use App\Services\OwnerStatements\OwnerStatementRows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerStatementController extends Controller
{
    public function index(Request $request, Property $property, OwnerStatementRows $rows): Response
    {
        $month = $request->query('month');
        abort_if($month === null && $request->query->has('month'), 404);

        $props = $rows->index($property, $month);
        abort_if($props === null, 404);

        return Inertia::render('finance/owner-statements/index', [
            ...$props,
            'canManage' => $request->user()->can(PermissionEnum::OwnerStatementsManage->value),
            'canViewSettings' => $request->user()->can(PermissionEnum::SettingsManage->value),
        ]);
    }

    public function show(Request $request, Property $property, UnitOwner $unitOwner, string $month, OwnerStatementRows $rows): Response
    {
        $date = OwnerStatementRows::parseMonth($month);
        abort_if($date === null, 404);

        $revision = $request->query('revision');
        abort_if($revision !== null && (! is_string($revision) || ! preg_match('/^[1-9][0-9]{0,4}$/D', $revision)), 404);
        $props = $rows->detail($property, $unitOwner, $date, $revision === null ? null : (int) $revision);
        abort_if($props === null, 404);
        $canManage = $request->user()->can(PermissionEnum::OwnerStatementsManage->value);

        return Inertia::render('finance/owner-statements/show', [
            ...$props,
            'canManage' => $canManage,
            'bank' => OwnerPayouts::bank($unitOwner, full: $canManage),
            'payment' => OwnerPayouts::payment($unitOwner, $date),
            'paymentStatuses' => OwnerPaymentStatus::options(),
            'paymentMethods' => OwnerPaymentMethod::options(),
        ]);
    }

    public function issue(IssueOwnerStatementRequest $request, Property $property, UnitOwner $unitOwner, string $month, IssueOwnerStatement $issue): RedirectResponse
    {
        $date = OwnerStatementRows::parseMonth($month);
        abort_if($date === null, 404);

        $result = $issue($request->user(), $property, $unitOwner, $date, $request->revision());
        $success = $request->revision() === 0 ? __('Owner statement issued.') : __('Owner statement reissued.');
        Inertia::flash('toast', $result->refusal === null
            ? ['type' => 'success', 'message' => $success]
            : ['type' => 'error', 'message' => $result->refusal]);

        return back();
    }

    public function issueAll(Request $request, Property $property, string $month, IssueAllOwnerStatements $issue): RedirectResponse
    {
        $date = OwnerStatementRows::parseMonth($month);
        abort_if($date === null, 404);

        $result = $issue($request->user(), $property, $date);
        $message = trans_choice(':count statement issued.|:count statements issued.', $result->issued);
        if ($result->refusals !== []) {
            $reasons = array_map(fn (array $refusal): string => $refusal['ownerName'].': '.$refusal['message'], $result->refusals);
            $message .= ' '.implode(' ', $reasons);
        }

        Inertia::flash('toast', [
            'type' => $result->refusal !== null || $result->refusals !== [] ? 'error' : 'success',
            'message' => $result->refusal ?? $message,
        ]);

        return back();
    }
}
