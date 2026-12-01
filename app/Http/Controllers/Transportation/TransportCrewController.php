<?php

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\DeleteTransportCrewMember;
use App\Actions\Transportation\SaveTransportCrewMember;
use App\Data\Transportation\TransportCrewMemberData;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportCrewMemberRequest;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Services\Transportation\TransportCrewUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Transportation › Crew: one list of skippers, boat crew and drivers. A person can drive in the morning and
 * crew a boat in the afternoon. See docs/24-transportation/05-vehicles-crew.md#crew.
 */
class TransportCrewController extends Controller
{
    /** An old Boats or Transfers settings link. */
    public function redirectToIndex(Property $property): RedirectResponse
    {
        return to_route('settings.transportation.crew.index', $property);
    }

    public function index(Property $property, TransportCrewUsage $usage): Response
    {
        $upcoming = $usage->upcomingCounts($property);

        return Inertia::render('settings/transportation/crew', [
            'modes' => Transportation::modeValues($property),
            'crew' => TransportCrewMember::query()
                ->where('property_id', $property->id)
                ->orderBy('name')
                ->get()
                ->map(fn (TransportCrewMember $crewMember): TransportCrewMemberData => TransportCrewMemberData::fromModel($crewMember, $upcoming[$crewMember->id] ?? 0))
                ->all(),
        ]);
    }

    public function store(TransportCrewMemberRequest $request, Property $property, SaveTransportCrewMember $save): RedirectResponse
    {
        $crewMember = $save($request->user(), $property, $request->crewMemberAttributes());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $crewMember->name])]);

        return back();
    }

    /**
     * The Available switch sends the full row with a new `active`, so the toast names the change. Other saves say "saved".
     */
    public function update(TransportCrewMemberRequest $request, Property $property, TransportCrewMember $crewMember, SaveTransportCrewMember $save): RedirectResponse
    {
        $wasActive = $crewMember->active;
        $crewMember = $save($request->user(), $property, $request->crewMemberAttributes(), $crewMember);

        $message = match (true) {
            $crewMember->active && ! $wasActive => __(':name is available.', ['name' => $crewMember->name]),
            ! $crewMember->active && $wasActive => __(':name is unavailable.', ['name' => $crewMember->name]),
            default => __(':name saved.', ['name' => $crewMember->name]),
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function destroy(Request $request, Property $property, TransportCrewMember $crewMember, DeleteTransportCrewMember $delete): RedirectResponse
    {
        Inertia::flash('toast', $delete($request->user(), $crewMember)
            ? ['type' => 'success', 'message' => __(':name deleted.', ['name' => $crewMember->name])]
            : ['type' => 'error', 'message' => __(':name is on upcoming trips. Take them off those trips first, or turn them off.', ['name' => $crewMember->name])]);

        return back();
    }
}
