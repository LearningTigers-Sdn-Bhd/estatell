<?php

namespace App\Services\Boats;

use App\Enums\TransportDirection;
use App\Models\TransportCrewMember;
use App\Models\TransportDeparture;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One sailing of a departure on a date, as the pages read it: stored (`$sailing` set) or the main sailing built in memory
 * from the timetable (`$sailing` null). Times are `HH:MM`, the sailing's own or else the timetable's. `$seats` is the
 * limit of this sailing, null for none. An extra trip has no departure (`$departure` null): it carries its own direction and
 * pick-up point. See docs/24-transportation/04-sailings.md.
 */
final class DateSailing
{
    /**
     * @param  Collection<int, TransportCrewMember>  $crew  The one in charge (`pivot->in_charge`) first, then the assistants.
     */
    public function __construct(
        public readonly ?TransportDeparture $departure,
        public readonly TransportDirection $direction,
        public readonly ?string $pickupPoint,
        public readonly CarbonImmutable $date,
        public readonly ?TransportRun $sailing,
        public readonly bool $isMain,
        public readonly ?TransportVehicle $boat,
        public readonly Collection $crew,
        public readonly string $leavesAt,
        public readonly string $arrivesAt,
        public readonly bool $timeChanged,
        public readonly ?int $seats,
        public readonly bool $cancelled = false,
    ) {}

    /** A key that is the same for the stored and the in-memory form of the main sailing is not needed: one exists at a time. */
    public function key(): string
    {
        return $this->sailing === null ? 'main-'.$this->departure?->id : 'sailing-'.$this->sailing->id;
    }

    /** The id the sailings of a time are ordered by after the time: the row id, else the departure id. */
    public function sortId(): int
    {
        return $this->sailing->id ?? (int) $this->departure?->id;
    }

    /** The time at the property: the arrival for Boat in, the departure for Boat out. */
    public function propertyTime(): string
    {
        return $this->direction === TransportDirection::In ? $this->arrivesAt : $this->leavesAt;
    }

    /** An extra trip: a guest sailing that is not on the timetable. */
    public function isExtra(): bool
    {
        return $this->departure === null;
    }

    public function inCharge(): ?TransportCrewMember
    {
        return $this->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);
    }

    /** @return Collection<int, TransportCrewMember> */
    public function assistants(): Collection
    {
        return $this->crew->reject(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)->values();
    }
}
