<?php

namespace App\Actions\Housekeeping;

use App\Data\Housekeeping\HousekeepingBulkResultData;
use App\Enums\HousekeepingBulkAction;
use App\Enums\HousekeepingRefusal;
use App\Enums\HousekeepingStatus;
use App\Enums\NotificationType;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Collection;

class BulkUpdateRooms
{
    private const REMARK_LIMIT = 500;

    public function __construct(
        private UpdateRoomStatus $updateRoomStatus,
        private AssignHousekeeper $assignHousekeeper,
        private SetRoomPriority $setRoomPriority,
        private SetRoomRemark $setRoomRemark,
        private SetNeedsMaintenance $setNeedsMaintenance,
        private NotifyHousekeepingStaff $notify,
    ) {}

    /**
     * Run one housekeeping Action on every room. It is not one transaction: a refused room is skipped and the others
     * still run. A room that is already as wanted counts as done. Expects each room's `status` loaded. Assign and Needs
     * maintenance send one message for all the rooms they changed, not one per room.
     *
     * @param  Collection<int, Room>  $rooms
     * @param  User|null  $assignee  For `Assign`, null clears the assignment.
     * @param  string|null  $remark  For `AddRemark`, the text added after the room's remark.
     */
    public function __invoke(User $actor, Collection $rooms, HousekeepingBulkAction $action, ?User $assignee = null, ?string $remark = null): HousekeepingBulkResultData
    {
        $done = 0;
        $skipped = [];
        $changed = [];

        foreach ($rooms as $room) {
            $refusal = $this->run($actor, $room, $action, $assignee, $remark, $changed);

            if ($refusal === null) {
                $done++;
            } else {
                $skipped[] = ['number' => $room->number, 'refusal' => $refusal];
            }
        }

        match ($action) {
            HousekeepingBulkAction::Assign => ($this->notify)(NotificationType::RoomAssigned, $actor, $changed, $assignee),
            HousekeepingBulkAction::NeedsMaintenance => ($this->notify)(NotificationType::RoomNeedsMaintenance, $actor, $changed),
            default => null,
        };

        return new HousekeepingBulkResultData($done, $skipped);
    }

    /**
     * @param  list<Room>  $changed  Rooms whose assignment or maintenance flag changed, for one message at the end.
     */
    private function run(User $actor, Room $room, HousekeepingBulkAction $action, ?User $assignee, ?string $remark, array &$changed): ?HousekeepingRefusal
    {
        switch ($action) {
            case HousekeepingBulkAction::MarkClean:
                return ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Clean);
            case HousekeepingBulkAction::MarkInspected:
                return ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Inspected);
            case HousekeepingBulkAction::Assign:
                if (($this->assignHousekeeper)($actor, $room, $assignee, notify: false)) {
                    $changed[] = $room;
                }
                break;
            case HousekeepingBulkAction::SetPriority:
                ($this->setRoomPriority)($actor, $room, true, $room->status->priority_note);
                break;
            case HousekeepingBulkAction::ClearPriority:
                ($this->setRoomPriority)($actor, $room, false, null);
                break;
            case HousekeepingBulkAction::AddRemark:
                $existing = $room->status->remark;
                $combined = $existing === null || $existing === '' ? (string) $remark : $existing."\n".$remark;
                ($this->setRoomRemark)($actor, $room, mb_substr($combined, 0, self::REMARK_LIMIT));
                break;
            case HousekeepingBulkAction::NeedsMaintenance:
                if (($this->setNeedsMaintenance)($actor, $room, true, notify: false)) {
                    $changed[] = $room;
                }
                break;
        }

        return null;
    }
}
