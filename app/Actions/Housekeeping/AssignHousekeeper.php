<?php

namespace App\Actions\Housekeeping;

use App\Enums\NotificationType;
use App\Models\Room;
use App\Models\RoomStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssignHousekeeper
{
    public function __construct(private NotifyHousekeepingStaff $notify) {}

    /**
     * Assign a room to a housekeeper, or clear the assignment with null. The caller checks that the assignee is
     * active staff of the property. Returns whether the assignment changed. The new assignee gets `RoomAssigned`, unless
     * they assigned it themselves; pass `$notify` false when the caller sends one message for many rooms, or when no
     * message is wanted (the housekeeper already started cleaning).
     */
    public function __invoke(User $actor, Room $room, ?User $assignee, bool $notify = true): bool
    {
        $changed = DB::transaction(function () use ($actor, $room, $assignee): bool {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            if ($roomStatus->assigned_to === $assignee?->id) {
                return false;
            }

            $from = $roomStatus->assigned_to;
            $roomStatus->forceFill(['assigned_to' => $assignee?->id])->save();

            activity()
                ->performedOn($roomStatus)
                ->causedBy($actor)
                ->event('room_status.assigned')
                ->withProperties([
                    'property_id' => $room->property_id,
                    'room_id' => $room->id,
                    'from' => $from,
                    'to' => $assignee?->id,
                ])
                ->log('Room assigned');

            return true;
        });

        if ($changed && $notify && $assignee !== null) {
            ($this->notify)(NotificationType::RoomAssigned, $actor, [$room], $assignee);
        }

        return $changed;
    }
}
