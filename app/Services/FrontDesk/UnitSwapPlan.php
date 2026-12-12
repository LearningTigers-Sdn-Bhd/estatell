<?php

namespace App\Services\FrontDesk;

use App\Actions\Reservations\AssignmentResult;
use App\Models\Bed;
use App\Models\Room;
use Carbon\CarbonImmutable;

/**
 * Where each of two units is and the first night it would change rooms, or the refusal that stops the swap. The sides
 * are in the order the units were given.
 */
class UnitSwapPlan
{
    /**
     * @param  list<array{place: Room|Bed, label: string, roomTypeId: int, from: CarbonImmutable}>  $sides
     */
    private function __construct(
        public readonly ?AssignmentResult $refusal,
        public readonly array $sides,
    ) {}

    public static function refused(string $code, ?CarbonImmutable $date = null, ?string $place = null): self
    {
        return new self(AssignmentResult::refused($code, $date, $place), []);
    }

    /**
     * @param  list<array{place: Room|Bed, label: string, roomTypeId: int, from: CarbonImmutable}>  $sides
     */
    public static function ready(array $sides): self
    {
        return new self(null, $sides);
    }
}
