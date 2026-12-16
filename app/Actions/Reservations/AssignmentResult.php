<?php

namespace App\Actions\Reservations;

use App\Actions\Facilities\FacilityBookingsMoved;
use Carbon\CarbonInterface;

/**
 * What `AssignRoom`, `AssignBed`, `MoveUnit`, `SwapUnitRooms` and `AutoAssignRooms` return: done, or a refusal code and the first night that is not free (a swap also names the room in `place`). `MoveUnitStay` adds the facility bookings that moved with the new dates. The codes name the room or the bed.
 */
class AssignmentResult
{
    public const REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const REFUSAL_ROOM_NOT_FOUND = 'room_not_found';

    public const REFUSAL_BED_NOT_FOUND = 'bed_not_found';

    public const REFUSAL_ROOM_NOT_FREE = 'room_not_free';

    public const REFUSAL_BED_NOT_FREE = 'bed_not_free';

    public const REFUSAL_REASON_REQUIRED = 'reason_required';

    public const REFUSAL_NIGHT_INVALID = 'night_invalid';

    public const REFUSAL_NIGHT_IN_PAST = 'night_in_past';

    public const REFUSAL_ROOM_TYPE_NOT_ALLOWED = 'room_type_not_allowed';

    public const REFUSAL_WHOLE_STAY_REQUIRED = 'whole_stay_required';

    public const REFUSAL_UNCHANGED = 'unchanged';

    public const REFUSAL_NO_FREE_UNIT = 'no_free_unit';

    public const REFUSAL_DAY_USE_UNIT = 'day_use_unit';

    public const REFUSAL_SWAP_UNIT_NOT_FOUND = 'swap_unit_not_found';

    public const REFUSAL_SWAP_NO_ROOM = 'swap_no_room';

    public const REFUSAL_SWAP_WHOLE_DORM = 'swap_whole_dorm';

    public const REFUSAL_SWAP_ROOM_TAKEN = 'swap_room_taken';

    private function __construct(
        public readonly ?string $refusal,
        public readonly ?CarbonInterface $date,
        public readonly ?string $place = null,
        public readonly ?FacilityBookingsMoved $facilityBookings = null,
    ) {}

    public static function assigned(?FacilityBookingsMoved $facilityBookings = null): self
    {
        return new self(null, null, facilityBookings: $facilityBookings);
    }

    public static function refused(string $refusal, ?CarbonInterface $date = null, ?string $place = null): self
    {
        return new self($refusal, $date, $place);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
