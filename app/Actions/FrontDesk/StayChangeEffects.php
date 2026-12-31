<?php

namespace App\Actions\FrontDesk;

use App\Actions\Facilities\FacilityBookingsMoved;

/**
 * What a stay date change did besides the nights: the facility bookings (`MoveFacilityBookingsWithStay`) and the
 * dated add-ons (`ShiftAddOnsWithStay`) that moved, stayed, or were cancelled or removed. `note()` is the sentence
 * the toast adds, and `needsCheck()` turns the toast into a warning.
 */
class StayChangeEffects
{
    public function __construct(
        public readonly FacilityBookingsMoved $facilityBookings = new FacilityBookingsMoved,
        public readonly AddOnsShifted $addOns = new AddOnsShifted,
        /** @var list<string> The extra beds that are not free on the new nights, or not in the new stay. */
        public readonly array $extraBeds = [],
    ) {}

    public static function none(): self
    {
        return new self;
    }

    public function plus(self $other): self
    {
        return new self($this->facilityBookings->plus($other->facilityBookings), $this->addOns->plus($other->addOns), [...$this->extraBeds, ...$other->extraBeds]);
    }

    /**
     * Whether staff should look at something: a booking or add-on stayed on its date, was cancelled or was removed.
     */
    public function needsCheck(): bool
    {
        return $this->facilityBookings->cancelled !== [] || $this->facilityBookings->kept !== []
            || $this->addOns->kept !== [] || $this->addOns->removed !== [] || $this->extraBeds !== [];
    }

    /**
     * The sentences for the toast, or null when the change touched no booking and no add-on.
     */
    public function note(): ?string
    {
        $parts = [];
        $moved = $this->facilityBookings->moved + $this->addOns->moved;

        if ($moved > 0) {
            $parts[] = trans_choice(':count activity or add-on moved with the stay.|:count activities and add-ons moved with the stay.', $moved);
        }

        if ($this->facilityBookings->cancelled !== []) {
            $parts[] = __('Cancelled, after the new departure: :items.', ['items' => implode(', ', $this->facilityBookings->cancelled)]);
        }

        if ($this->addOns->removed !== []) {
            $parts[] = __('Removed, outside the new dates: :items.', ['items' => implode(', ', $this->addOns->removed)]);
        }

        $chosen = $this->facilityBookings->chosen + $this->addOns->chosen;

        if ($chosen > 0) {
            $parts[] = trans_choice(':count activity or add-on set as you chose.|:count activities and add-ons set as you chose.', $chosen);
        }

        $kept = [...$this->facilityBookings->kept, ...$this->addOns->kept];

        if ($kept !== []) {
            $parts[] = __('Check these, they stayed on their date: :items.', ['items' => implode(', ', $kept)]);
        }

        if ($this->extraBeds !== []) {
            $parts[] = __('Check the extra beds, not free or not needed on every night: :items.', ['items' => implode(', ', array_unique($this->extraBeds))]);
        }

        return $parts === [] ? null : implode(' ', $parts);
    }
}
