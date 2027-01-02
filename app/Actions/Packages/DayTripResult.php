<?php

namespace App\Actions\Packages;

use App\Actions\Facilities\FacilityBookingResult;
use App\Models\Event;

/**
 * What `AddDayTrip` returns: the day trip's event, or a refusal code. A refusal of `BookTour` keeps that result in
 * `tour`, for its message and field.
 */
final readonly class DayTripResult
{
    public const string REFUSAL_ACCESS_DENIED = 'day_trip_access_denied';

    private function __construct(
        public ?Event $event,
        public ?string $refusal,
        public ?FacilityBookingResult $tour = null,
        public ?string $lodgeName = null,
    ) {}

    public static function added(Event $event): self
    {
        return new self($event, null);
    }

    public static function refused(string $refusal, ?string $lodgeName = null): self
    {
        return new self(null, $refusal, lodgeName: $lodgeName);
    }

    public static function fromTour(FacilityBookingResult $tour): self
    {
        return new self(null, (string) $tour->refusal, $tour);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
