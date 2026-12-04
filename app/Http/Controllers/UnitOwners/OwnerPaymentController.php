<?php

namespace App\Http\Controllers\UnitOwners;

use App\Actions\OwnerStatements\ReportOwnerPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\UnitOwners\OwnerReportPaymentRequest;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Services\OwnerStatements\OwnerStatementRows;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** An owner telling the operator they paid. Scoped to the unit owner of the active link, never taken from the request. */
class OwnerPaymentController extends Controller
{
    public function store(OwnerReportPaymentRequest $request, Property $property, string $month, ReportOwnerPayment $report): RedirectResponse
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);
        $date = OwnerStatementRows::parseMonth($month);
        abort_if($date === null, 404);

        $refusal = $report($request->user(), $link->unitOwner, $date, $request->report());
        Inertia::flash('toast', $refusal === null
            ? ['type' => 'success', 'message' => __('Thanks. Your operator will confirm your payment.')]
            : ['type' => 'error', 'message' => $refusal]);

        return back();
    }
}
