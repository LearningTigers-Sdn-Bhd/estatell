<?php

namespace App\Actions\DoorLocks;

use App\Actions\Notifications\NotifyConnectionProblem;
use App\Enums\NotificationType;
use App\Enums\PasscodeStatus;
use App\Enums\UnitStatus;
use App\Models\DoorCard;
use App\Models\DoorPasscode;
use App\Models\ReservationUnit;
use Illuminate\Support\Facades\Cache;

/**
 * Tell staff who check in guests that a stay's door PIN or card could not be made, once the sync has stopped trying.
 * Sends nothing unless the stay is checked in and has a Failed PIN or card, and at most once in `QUIET_HOURS` for one stay, so a guest
 * pressing "Try again" does not send one each time. See docs/04-notifications/05-in-app-notifications.md.
 */
class NotifyDoorKeyFailed
{
    public const int QUIET_HOURS = 12;

    public function __construct(private NotifyConnectionProblem $notify) {}

    public function __invoke(ReservationUnit $unit): void
    {
        if ($unit->status !== UnitStatus::CheckedIn) {
            return;
        }

        $failed = DoorPasscode::query()->where('reservation_unit_id', $unit->id)->where('status', PasscodeStatus::Failed)->exists()
            || DoorCard::query()->where('reservation_unit_id', $unit->id)->where('status', PasscodeStatus::Failed)->exists();

        if (! $failed || ! Cache::add("door-key-failed-notified:{$unit->id}", true, now()->addHours(self::QUIET_HOURS))) {
            return;
        }

        $unit->loadMissing(['property', 'reservation']);

        ($this->notify)(
            $unit->property,
            NotificationType::DoorKeyFailed,
            __('Door PIN or card failed'),
            __('Booking :reference. The lock did not take the guest\'s PIN or card. Open the reservation to issue it again.', ['reference' => $unit->reservation->reference]),
            route('reservations.show', ['property' => $unit->property->code, 'reservation' => $unit->reservation_id]),
        );
    }
}
