<?php

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\AssignmentResult;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\WebhookEvent;
use App\Events\StayRoomChanged;
use App\Models\Bed;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\User;
use App\Services\FrontDesk\UnitSwapPlan;
use App\Services\FrontDesk\UnitSwapRule;
use Illuminate\Support\Facades\DB;

class SwapUnitRooms
{
    public function __construct(
        private UnitSwapRule $rule,
        private TriggerWebhook $triggerWebhook,
    ) {}

    /**
     * Swap the rooms or beds of two units in one step, with a reason. It works in a full hotel and while the last guest
     * has not left yet, because neither room has to be empty in between. Each unit moves from the business date (or its
     * arrival, when later) to its departure and keeps its earlier nights, dates and prices. `UnitSwapRule` decides: the
     * dates may differ as long as no other stay, block or day use is in the way.
     *
     * Both units and their room types are locked first, in id order. A refusal writes and logs nothing.
     * See docs/18-front-desk/02-room-and-bed-assignment.md#swap-rooms.
     */
    public function __invoke(User $actor, ReservationUnit $unit, ReservationUnit $other, string $reason): AssignmentResult
    {
        $reason = trim($reason);

        if ($reason === '') {
            return AssignmentResult::refused(AssignmentResult::REFUSAL_REASON_REQUIRED);
        }

        return DB::transaction(function () use ($actor, $unit, $other, $reason): AssignmentResult {
            $units = ReservationUnit::query()->whereKey([$unit->id, $other->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            RoomType::query()->whereKey($units->pluck('room_type_id')->unique()->all())->orderBy('id')->lockForUpdate()->get();
            $first = $units->get($unit->id);
            $second = $units->get($other->id);

            if ($first === null || $second === null) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_SWAP_UNIT_NOT_FOUND);
            }

            $plan = $this->rule->plan($first, $second);

            if ($plan->refusal !== null) {
                return $plan->refusal;
            }

            // The first unit lets go of its room before the second takes it: a room holds one unit a night.
            $first->nights()->whereDate('date', '>=', $plan->sides[0]['from']->toDateString())->update(['room_id' => null, 'bed_id' => null]);
            $this->move($actor, $second, $plan, 1, 0, $reason);
            $this->move($actor, $first, $plan, 0, 1, $reason);

            foreach ($units->pluck('reservation_id')->unique() as $reservationId) {
                ($this->triggerWebhook)(WebhookEvent::BookingUpdated, $first->property_id, Reservation::class, (int) $reservationId);
            }

            return AssignmentResult::assigned();
        });
    }

    private function move(User $actor, ReservationUnit $unit, UnitSwapPlan $plan, int $own, int $other, string $reason): void
    {
        ['from' => $from, 'label' => $fromLabel] = $plan->sides[$own];
        ['place' => $place, 'label' => $toLabel, 'roomTypeId' => $roomTypeId] = $plan->sides[$other];
        $isBed = $place instanceof Bed;

        $unit->nights()->whereDate('date', '>=', $from->toDateString())->update([
            'room_id' => $isBed ? null : $place->id,
            'bed_id' => $isBed ? $place->id : null,
        ]);

        if ($unit->room_type_id !== $roomTypeId) {
            $unit->room_type_id = $roomTypeId;
            $unit->save();
        }

        activity()
            ->performedOn($unit->reservation)
            ->causedBy($actor)
            ->event('reservation.room_swapped')
            ->withProperties([
                'property_id' => $unit->property_id,
                'reservation_unit_id' => $unit->id,
                'from_night' => $from->toDateString(),
                'from' => $fromLabel,
                'to' => $toLabel,
                'room_type_id' => $roomTypeId,
                'reason' => $reason,
            ])
            ->log('Room swapped');

        StayRoomChanged::dispatch($unit->property_id, $unit->id);
    }
}
