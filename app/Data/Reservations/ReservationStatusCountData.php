<?php

namespace App\Data\Reservations;

use App\Enums\ReservationStatus;
use Spatie\LaravelData\Data;

/**
 * One status tab with its count. `value` is empty for the All tab.
 */
class ReservationStatusCountData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
        public int $count,
    ) {}

    /**
     * The Status filter of the reservations list: one option per status with its count.
     *
     * @param  array<string, int>  $counts  By status value
     * @return list<self>
     */
    public static function options(array $counts): array
    {
        return array_map(
            fn (ReservationStatus $status): self => new self($status->value, $status->label(), $counts[$status->value] ?? 0),
            ReservationStatus::cases(),
        );
    }
}
