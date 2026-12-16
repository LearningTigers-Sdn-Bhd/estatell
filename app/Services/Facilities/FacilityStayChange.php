<?php

namespace App\Services\Facilities;

use App\Models\FacilityBooking;
use Carbon\CarbonImmutable;

/**
 * What a stay date change does to one facility booking (`FacilityBookingStayPlan`): it moves to `to`, it is
 * cancelled because it falls after the new departure, or it stays on its date for `reason`. `chosen` marks what staff
 * picked in the form (`StayChoices`) in place of the suggestion. `problem` says why a choice cannot apply:
 * `StayChoiceCheck` refuses the change for it.
 */
class FacilityStayChange
{
    public const string MOVE = 'move';

    public const string CANCEL = 'cancel';

    public const string KEEP = 'keep';

    /** Already on the folio (a `facility:{id}` line exists). */
    public const string REASON_POSTED = 'posted';

    /** The facility is full at the new date. */
    public const string REASON_FULL = 'full';

    /** The new date is before the business date. */
    public const string REASON_PAST = 'past';

    /** The chosen date is full and the choice does not overbook. */
    public const string PROBLEM_FULL = 'full';

    /** The chosen date is before the business date. */
    public const string PROBLEM_PAST = 'past';

    public function __construct(
        public readonly FacilityBooking $booking,
        public readonly string $outcome,
        public readonly ?string $to = null,
        public readonly ?string $reason = null,
        public readonly bool $chosen = false,
        public readonly ?string $problem = null,
    ) {}

    /** "{facility} · {date}", the booking as staff know it. */
    public function label(): string
    {
        return $this->booking->facility->name.' · '.$this->booking->booking_date->translatedFormat('j M');
    }

    /** One line for the Change dates preview. */
    public function describe(): string
    {
        $to = $this->to === null ? null : CarbonImmutable::parse($this->to)->translatedFormat('j M');

        return match (true) {
            $this->outcome === self::MOVE => __(':booking moves to :date', ['booking' => $this->label(), 'date' => $to]),
            $this->outcome === self::CANCEL => __(':booking is cancelled: it is after the new departure', ['booking' => $this->label()]),
            $this->reason === self::REASON_POSTED => __(':booking stays on its date: it is already on the folio', ['booking' => $this->label()]),
            $this->reason === self::REASON_FULL => __(':booking stays on its date: it is full on :date', ['booking' => $this->label(), 'date' => $to]),
            default => __(':booking stays on its date: :date has passed', ['booking' => $this->label(), 'date' => $to]),
        };
    }
}
