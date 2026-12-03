<?php

namespace App\Data\StayView;

use App\Models\RoomBlock;
use Spatie\LaravelData\Data;

/**
 * An open room block in the window. A block with no bed takes the whole room, so every bed of a dorm room.
 * `firstNight` and `lastNight` are `Y-m-d`, both included. `notes` go back with a Timeline Unblock that moves a date,
 * because a block saves its reason and notes together. They are sent only to staff with `rooms.block`, who can read
 * them on the Room blocks page anyway; everyone else gets null.
 */
class BlockData extends Data
{
    public function __construct(
        public int $id,
        public int $roomId,
        public ?int $bedId,
        public string $firstNight,
        public string $lastNight,
        public string $reason,
        public string $reasonLabel,
        public ?string $notes,
    ) {}

    public static function fromModel(RoomBlock $block, bool $withNotes = false): self
    {
        return new self(
            id: $block->id,
            roomId: $block->room_id,
            bedId: $block->bed_id,
            firstNight: $block->starts_on->toDateString(),
            lastNight: $block->ends_on->toDateString(),
            reason: $block->reason->value,
            reasonLabel: $block->reason->label(),
            notes: $withNotes ? $block->notes : null,
        );
    }
}
