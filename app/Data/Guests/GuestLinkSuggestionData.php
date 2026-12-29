<?php

namespace App\Data\Guests;

use App\Enums\GuestMatchReason;
use App\Models\Guest;
use App\Services\Guests\GuestDifferences;
use Spatie\LaravelData\Data;

/**
 * A guest of another property of the group who is probably the same person, with the details that differ.
 */
class GuestLinkSuggestionData extends Data
{
    /**
     * @param  list<string>  $reasons  Labels, for example "Same phone".
     * @param  list<GuestDifferenceData>  $differences
     */
    public function __construct(
        public int $id,
        public string $fullName,
        public string $propertyName,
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
            array_map(fn (GuestMatchReason $reason): string => $reason->label(), $match['reasons']),
            array_map(fn (string $detail): GuestDifferenceData => GuestDifferenceData::fromGuests($detail, $here, $there), app(GuestDifferences::class)->conflicts($here, $there)),
        );
    }
}
