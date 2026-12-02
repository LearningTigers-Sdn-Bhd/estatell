<?php

namespace App\Data\UnitOwners;

use App\Data\Shared\BadgeData;
use App\Enums\UnitStatus;
use Spatie\LaravelData\Data;

/**
 * One stay in one of the owner's units: only the nights the owner owns. Never a guest name, contact, reservation code or note. Amount is null unless the property shows amounts.
 */
class OwnerStayRowData extends Data
{
    public function __construct(
        public string $roomNumber,
        public string $roomTypeName,
        public string $firstNight,
        public string $lastNight,
        public int $nights,
        public string $guests,
        public BadgeData $status,
        public ?string $source,
        public ?string $amount,
    ) {}

    public static function fromStay(\stdClass $stay): self
    {
        $adults = (int) $stay->adults;
        $children = (int) $stay->children;

        return new self(
            roomNumber: (string) $stay->room_number,
            roomTypeName: (string) $stay->room_type_name,
            firstNight: (string) $stay->first_night,
            lastNight: (string) $stay->last_night,
            nights: (int) $stay->nights,
            guests: trans_choice(':count adult|:count adults', $adults)
                .($children > 0 ? ', '.trans_choice(':count child|:count children', $children) : ''),
            status: BadgeData::fromUnitStatus(UnitStatus::from((string) $stay->status)),
            source: $stay->source === null ? null : (string) $stay->source,
            amount: $stay->amount === null ? null : (string) $stay->amount,
        );
    }
}
