<?php

namespace App\Data\Packages;

use Spatie\LaravelData\Data;

/**
 * The package booking page's quote: the package price at the selling lodge with each room's parts, and the pax tier it
 * was read from (`minPax`–`maxPax`, null is open) for the party's paying guests. Or why it cannot be priced (`error`).
 * The server works it out; the page only shows it.
 */
class PackageQuoteData extends Data
{
    /**
     * @param  list<PackageQuoteRoomData>  $rooms
     */
    public function __construct(
        public ?string $total,
        public ?string $error,
        public array $rooms = [],
        public ?int $payingPax = null,
        public ?int $minPax = null,
        public ?int $maxPax = null,
    ) {}

    public static function refused(string $error): self
    {
        return new self(null, $error);
    }
}
