<?php

namespace App\Actions\GuestRequests;

use App\Enums\GuestRequestRefusal;
use App\Enums\NotificationType;
use App\Models\GuestRequest;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

class AssignGuestRequest
{
    public function __construct(private StaffProperties $staffProperties, private NotifyGuestRequest $notify) {}

    /**
     * Give the request to a member of the same property, or take it back with null. The caller checks that the person
     * may work on requests; a person who may not open this property is refused here whatever their permissions. The new
     * assignee gets `GuestRequestAssigned`, unless they took the request themselves.
     */
    public function __invoke(User $actor, GuestRequest $request, ?User $assignee): GuestRequestResult
    {
        if ($assignee !== null && ! in_array($request->property_id, $this->staffProperties->activePropertyIds($assignee), true)) {
            return GuestRequestResult::refused(GuestRequestRefusal::AssigneeNotAllowed);
        }

        return DB::transaction(function () use ($actor, $request, $assignee): GuestRequestResult {
            $locked = GuestRequest::query()->where('property_id', $request->property_id)->lockForUpdate()->findOrFail($request->id);

            if ($locked->assigned_to === $assignee?->id) {
                return GuestRequestResult::done($locked);
            }

            $locked->forceFill(['assigned_to' => $assignee?->id])->save();

            activity()->performedOn($locked)->causedBy($actor)->event('guest_request.assigned')
                ->withProperties(['property_id' => $locked->property_id, 'assigned' => $assignee !== null])->log('Guest request assigned');

            if ($assignee !== null && $assignee->id !== $actor->id) {
                ($this->notify)($locked, NotificationType::GuestRequestAssigned, $assignee);
            }

            return GuestRequestResult::done($locked);
        });
    }
}
