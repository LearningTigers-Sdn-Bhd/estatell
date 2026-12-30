<?php

namespace App\Data\Guests;

use App\Enums\GuestMatchReason;
use App\Models\Guest;
use App\Services\Guests\GuestDifferences;
use App\Services\Guests\LinkedGuests;
use Spatie\LaravelData\Data;

/**
 * A guest of another property of the group who is probably the same person, with the details that differ.
 */
class GuestLinkSuggestionData extends Data
{
    /**
     * @param  list<string>  $linkedProperties  The other properties this guest is already linked with. They join the link too.
     * @param  list<string>  $reasons  Labels, for example "Same phone".
     * @param  list<GuestDifferenceData>  $differences
     */
    public function __construct(
        public int $id,
        public string $fullName,
        public string $propertyName,
        public bool $isVip,
        public array $linkedProperties,
        public array $reasons,
        public array $differences,
    ) {}

    /**
     * @param  array{guest: Guest, reasons: list<GuestMatchReason>}  $match
     */
    public static function fromMatch(Guest $here, array $match): self
    {
        $there = $match['guest'];

        return new self(
            $there->id,
            $there->full_name,
            $there->property->name,
            $there->is_vip,
            app(LinkedGuests::class)->propertyNames($there),
            array_map(fn (GuestMatchReason $reason): string => $reason->label(), $match['reasons']),
            array_map(fn (string $detail): GuestDifferenceData => GuestDifferenceData::fromGuests($detail, $here, $there), app(GuestDifferences::class)->conflicts($here, $there)),
        );
    }
}
