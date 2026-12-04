<?php

namespace App\Http\Controllers\UnitOwners;

use App\Actions\OwnerStatements\SaveOwnerBankAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerStatements\OwnerBankAccountRequest;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Services\OwnerStatements\OwnerPayouts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The owner's own bank details. They are scoped to the unit owner of the active link, never taken from the request. */
class OwnerBankController extends Controller
{
    public function show(Request $request, Property $property): Response
    {
        $owner = $this->link($request)->unitOwner;

        return Inertia::render('owner/bank', [
            'bank' => OwnerPayouts::bank($owner),
            'history' => OwnerPayouts::bankHistory($owner),
        ]);
    }

    public function update(OwnerBankAccountRequest $request, Property $property, SaveOwnerBankAccount $save): RedirectResponse
    {
        $changed = $save($request->user(), $this->link($request)->unitOwner, $request->bank(), SaveOwnerBankAccount::BY_OWNER);
        Inertia::flash('toast', ['type' => 'success', 'message' => $changed ? __('Bank details saved.') : __('Nothing changed.')]);

        return back();
    }

    private function link(Request $request): UnitOwnerUser
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);

        return $link;
    }
}
