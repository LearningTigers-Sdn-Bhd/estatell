<?php

namespace App\Data\Transportation;

use App\Models\TransportCrewMember;
use Spatie\LaravelData\Data;

/** One person on Settings › Transportation › Crew: a skipper, boat crew or a driver. Null `worksFor` is own staff. */
class TransportCrewMemberData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $phone,
        public ?string $worksFor,
        public bool $active,
    ) {}

    public static function fromModel(TransportCrewMember $crewMember): self
    {
        return new self($crewMember->id, $crewMember->name, $crewMember->phone, $crewMember->works_for, $crewMember->active);
    }
}
