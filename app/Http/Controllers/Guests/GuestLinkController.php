<?php

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\LinkGuests;
use App\Actions\Guests\UnlinkGuest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\LinkGuestRequest;
use App\Models\Guest;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GuestLinkController extends Controller
{
    /**
     * Link the guest with the same person's guest at another property of the group.
     */
    public function store(LinkGuestRequest $request, Property $property, Guest $guest, LinkGuests $linkGuests): RedirectResponse
    {
        Inertia::flash('toast', $linkGuests($request->user(), $guest, $request->integer('other_guest_id'), $request->choices())
            ? ['type' => 'success', 'message' => __(':name linked.', ['name' => $guest->refresh()->full_name])]
            : ['type' => 'error', 'message' => __('Not linked. The guests changed. Check the details and try again.')]);

        return to_route('guests.show', ['property' => $property, 'guest' => $guest]);
    }

    public function destroy(Request $request, Property $property, Guest $guest, UnlinkGuest $unlinkGuest): RedirectResponse
    {
        Inertia::flash('toast', $unlinkGuest($request->user(), $guest)
            ? ['type' => 'success', 'message' => __(':name unlinked.', ['name' => $guest->full_name])]
            : ['type' => 'error', 'message' => __(':name is not linked.', ['name' => $guest->full_name])]);

        return to_route('guests.show', ['property' => $property, 'guest' => $guest]);
    }
}
