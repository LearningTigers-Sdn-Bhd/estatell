<?php

namespace App\Http\Controllers\UnitOwners;

use App\Actions\UnitOwners\AssignRoomOwner;
use App\Actions\UnitOwners\EndRoomOwnerContract;
use App\Actions\UnitOwners\SetOwnershipShare;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerStatements\OwnershipShareRequest;
use App\Http\Requests\UnitOwners\AssignRoomOwnerRequest;
use App\Http\Requests\UnitOwners\EndRoomOwnerContractRequest;
use App\Models\Property;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwner;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RoomOwnershipController extends Controller
{
    public function store(AssignRoomOwnerRequest $request, Property $property, UnitOwner $unitOwner, AssignRoomOwner $assign): RedirectResponse
    {
        $result = $assign($request->user(), $property, $unitOwner, $request->room($property), $request->validated('starts_on'), $request->validated('share'));

        Inertia::flash('toast', $result->refusal === null
            ? ['type' => 'success', 'message' => __('Unit added.')]
            : ['type' => 'error', 'message' => $result->refusal]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    public function share(OwnershipShareRequest $request, Property $property, UnitOwner $unitOwner, RoomOwnerContract $contract, SetOwnershipShare $setShare): RedirectResponse
    {
        abort_unless($contract->property_id === $property->id, 404);

        if (! $setShare($request->user(), $contract, $request->validated('share'))) {
            $message = __('A statement already uses this share. End the ownership and add the unit again with the new share.');
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return to_route('settings.unit-owners.index', ['property' => $property])->withErrors(['share' => $message]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Owner share saved.')]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    public function end(EndRoomOwnerContractRequest $request, Property $property, UnitOwner $unitOwner, RoomOwnerContract $contract, EndRoomOwnerContract $end): RedirectResponse
    {
        abort_unless($contract->property_id === $property->id, 404);

        Inertia::flash('toast', $end($request->user(), $contract, $request->validated('ends_on'))
            ? ['type' => 'success', 'message' => __('Ownership ended.')]
            : ['type' => 'error', 'message' => __('This ownership has an end date, or the last night is before it started.')]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }
}
