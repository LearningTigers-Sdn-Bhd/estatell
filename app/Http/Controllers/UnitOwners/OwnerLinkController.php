<?php

namespace App\Http\Controllers\UnitOwners;

use App\Actions\UnitOwners\AcceptUnitOwnerLink;
use App\Actions\UnitOwners\DeclineUnitOwnerLink;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OwnerLinkController extends Controller
{
    public function accept(Request $request, string $unitOwnerUser, AcceptUnitOwnerLink $accept): RedirectResponse
    {
        $linkId = filter_var($unitOwnerUser, FILTER_VALIDATE_INT);

        abort_unless($linkId !== false && $accept($request->user(), $linkId), 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation accepted.')]);

        return to_route('owner.index');
    }

    public function decline(Request $request, string $unitOwnerUser, DeclineUnitOwnerLink $decline): RedirectResponse
    {
        $linkId = filter_var($unitOwnerUser, FILTER_VALIDATE_INT);

        abort_unless($linkId !== false && $decline($request->user(), $linkId), 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation declined.')]);

        return to_route('owner.index');
    }
}
