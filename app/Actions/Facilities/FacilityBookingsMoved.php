<?php

namespace App\Actions\Facilities;

/**
 * What `MoveFacilityBookingsWithStay` did: how many live bookings moved to the new dates, and the bookings it had to
 * leave on their date, each as "{facility} · {date}" for the message staff see.
 */
class FacilityBookingsMoved
{
    /**
     * @param  list<string>  $kept
     */
    public function __construct(
        public readonly int $moved = 0,
        public readonly array $kept = [],
    ) {}

    public static function none(): self
    {
        return new self;
    }

    /**
     * The sentence staff see after the change: how many bookings moved, and which stayed on their date. Null when the
     * change touched no booking.
     */
    public function note(): ?string
    {
        $parts = [];

        if ($this->moved > 0) {
            $parts[] = trans_choice(':count activity booking moved with the stay.|:count activity bookings moved with the stay.', $this->moved);
        }

        if ($this->kept !== []) {
            $parts[] = __('Check these, they stayed on their date: :bookings.', ['bookings' => implode(', ', $this->kept)]);
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    public function plus(self $other): self
    {
        return new self($this->moved + $other->moved, [...$this->kept, ...$other->kept]);
    }
}
