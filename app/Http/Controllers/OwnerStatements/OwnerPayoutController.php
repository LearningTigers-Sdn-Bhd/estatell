<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Actions\OwnerStatements\RecordOwnerPayment;
use App\Actions\OwnerStatements\SaveOwnerBankAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerStatements\OwnerBankAccountRequest;
use App\Http\Requests\OwnerStatements\OwnerPaymentRequest;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\OwnerStatements\OwnerStatementRows;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class OwnerPayoutController extends Controller
{
    public function bank(OwnerBankAccountRequest $request, Property $property, UnitOwner $unitOwner, SaveOwnerBankAccount $save): RedirectResponse
    {
        $changed = $save($request->user(), $unitOwner, $request->bank(), SaveOwnerBankAccount::BY_OPERATOR);
        Inertia::flash('toast', ['type' => 'success', 'message' => $changed ? __('Bank details saved.') : __('Nothing changed.')]);

        return back();
    }

    public function payment(OwnerPaymentRequest $request, Property $property, UnitOwner $unitOwner, string $month, RecordOwnerPayment $record): RedirectResponse
    {
        $date = OwnerStatementRows::parseMonth($month);
        abort_if($date === null, 404);

        $refusal = $record($request->user(), $unitOwner, $date, $request->payment());
        Inertia::flash('toast', $refusal === null
            ? ['type' => 'success', 'message' => __('Payment saved.')]
            : ['type' => 'error', 'message' => $refusal]);

        return back();
    }
}
