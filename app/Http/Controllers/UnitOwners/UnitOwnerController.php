<?php

namespace App\Http\Controllers\UnitOwners;

use App\Actions\UnitOwners\ArchiveUnitOwner;
use App\Actions\UnitOwners\CreateUnitOwner;
use App\Actions\UnitOwners\SetUnitOwnerAmountsVisible;
use App\Actions\UnitOwners\UnitOwnerLoginResult;
use App\Actions\UnitOwners\UpdateUnitOwner;
use App\Data\UnitOwners\UnitOwnerRoomOptionData;
use App\Data\UnitOwners\UnitOwnerRowData;
use App\Enums\Gender;
use App\Enums\UnitOwnerKind;
use App\Enums\UnitOwnerLoginOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\UnitOwners\UnitOwnerAmountsRequest;
use App\Http\Requests\UnitOwners\UnitOwnerRequest;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnitOwnerController extends Controller
{
    public function index(Request $request, Property $property, CurrentBusinessDate $businessDate, UnitOwnerLoginCheck $check): Response
    {
        $today = $businessDate->date($property) ?? now($property->settings?->time_zone);
        $recentLinkId = $check->recentLinkId($request->session()->get('new_unit_owner_login'), $request->user());

        return Inertia::render('settings/unit-owners/index', [
            'owners' => fn () => UnitOwnerRowData::forProperty($property, $check, $recentLinkId),
            'rooms' => fn () => UnitOwnerRoomOptionData::forProperty($property, $today),
            'kinds' => UnitOwnerKind::options(),
            'genders' => Gender::options(),
            'showAmounts' => $property->settings->unit_owner_show_amounts ?? false,
            'today' => $today->toDateString(),
        ]);
    }

    public function store(UnitOwnerRequest $request, Property $property, CreateUnitOwner $create): RedirectResponse
    {
        try {
            $result = $create($request->user(), $property, $request->details(), $request->validated('login_email'));
        } catch (UniqueConstraintViolationException $exception) {
            $this->handleNameConflict($exception);
        }

        return $this->saved($request, $property, $result, __('Unit owner added.'));
    }

    public function update(UnitOwnerRequest $request, Property $property, UnitOwner $unitOwner, UpdateUnitOwner $update): RedirectResponse
    {
        try {
            $result = $update($request->user(), $unitOwner, $request->details(), $request->validated('login_email'));
        } catch (UniqueConstraintViolationException $exception) {
            $this->handleNameConflict($exception);
        }

        return $this->saved($request, $property, $result, __('Unit owner updated.'));
    }

    public function destroy(Request $request, Property $property, UnitOwner $unitOwner, ArchiveUnitOwner $archive): RedirectResponse
    {
        Inertia::flash('toast', $archive($request->user(), $unitOwner)
            ? ['type' => 'success', 'message' => __('Unit owner archived.')]
            : ['type' => 'error', 'message' => __('This unit owner could not be archived. End their ownerships first.')]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    public function statements(Property $property): never
    {
        abort(501);
    }

    public function otaCommission(Property $property, BookingSource $bookingSource): never
    {
        abort(501);
    }

    public function amounts(UnitOwnerAmountsRequest $request, Property $property, SetUnitOwnerAmountsVisible $setVisibility): RedirectResponse
    {
        $setVisibility($request->user(), $property, $request->boolean('show_amounts'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room amounts visibility saved.')]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    private function saved(UnitOwnerRequest $request, Property $property, UnitOwnerLoginResult $result, string $message): RedirectResponse
    {
        if ($result->refusal !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $result->refusal->message()]);

            return back()->withErrors(['login_email' => $result->refusal->message()])->withInput();
        }

        if ($result->outcome === UnitOwnerLoginOutcome::Created && $result->link !== null) {
            $request->session()->put('new_unit_owner_login', [
                'link_id' => $result->link->id,
                'staff_id' => $request->user()->id,
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]);
            $message = __('Unit owner saved. Copy the sign-in message to share the temporary password.');
        }

        if ($result->outcome === UnitOwnerLoginOutcome::Invited) {
            $message = __('Unit owner saved. Invitation sent.');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    private function handleNameConflict(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->errorInfo[2] ?? '', '"unit_owners_active_name_unique"')) {
            throw ValidationException::withMessages(['name' => __('A unit owner with this name already exists.')]);
        }

        throw $exception;
    }
}
