<?php

namespace App\Actions\Housekeeping;

use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\NotificationType;
use App\Enums\WebhookEvent;
use App\Models\Room;
use App\Models\RoomStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SetNeedsMaintenance
{
    public function __construct(private NotifyHousekeepingStaff $notify) {}

    /**
     * Raise or dismiss the "needs maintenance" flag of a room. The flag changes neither the status nor availability.
     * Returns whether the flag changed. Raising it tells staff who can block rooms (`RoomNeedsMaintenance`); pass
     * `$notify` false when the caller sends one message for many rooms.
     */
    public function __invoke(User $actor, Room $room, bool $needsMaintenance, bool $notify = true): bool
    {
        $changed = DB::transaction(function () use ($actor, $room, $needsMaintenance): bool {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            if ($roomStatus->needs_maintenance === $needsMaintenance) {
                return false;
            }

            $roomStatus->forceFill(['needs_maintenance' => $needsMaintenance])->save();

            activity()
                ->performedOn($roomStatus)
                ->causedBy($actor)
                ->event($needsMaintenance ? 'room_status.maintenance_flagged' : 'room_status.maintenance_cleared')
                ->withProperties([
                    'property_id' => $room->property_id,
                    'room_id' => $room->id,
                ])
                ->log($needsMaintenance ? 'Room flagged for maintenance' : 'Room maintenance flag cleared');

            if ($needsMaintenance) {
                app(TriggerWebhook::class)(WebhookEvent::RoomMaintenanceFlagged, $room->property_id, Room::class, $room->id);
            }

            return true;
        });

        if ($changed && $notify && $needsMaintenance) {
            ($this->notify)(NotificationType::RoomNeedsMaintenance, $actor, [$room]);
        }

        return $changed;
    }
}
