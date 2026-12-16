<?php

namespace App\Actions\Facilities;

/**
 * What `MoveFacilityBookingsWithStay` did: how many live bookings moved to the new dates, those it cancelled because
 * they fell after the new departure, and those it left on their date, each as "{facility} · {date}".
 */
class FacilityBookingsMoved
{
    /**
     * @param  list<string>  $cancelled
     * @param  list<string>  $kept
     */
    public function __construct(
        public readonly int $moved = 0,
        public readonly array $cancelled = [],
        public readonly array $kept = [],
    ) {}

    public static function none(): self
    {
        return new self;
    }

    public function plus(self $other): self
    {
        return new self($this->moved + $other->moved, [...$this->cancelled, ...$other->cancelled], [...$this->kept, ...$other->kept]);
    }
}
