<?php

namespace App\Actions\ExtraBeds;

use App\Models\UnitExtraBed;

/**
 * What assigning, changing or removing an extra bed returns: the bed (null once removed), or a refusal code with a
 * detail: the full night for `extra_bed_full`, or the message of a refused guest change. A refusal writes nothing.
 */
final readonly class UnitExtraBedResult
{
    public const string REFUSAL_NOT_FOUND = 'extra_bed_not_found';

    public const string REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const string REFUSAL_NOT_FOR_UNIT = 'extra_bed_not_for_unit';

    public const string REFUSAL_DATES_INVALID = 'extra_bed_dates_invalid';

    public const string REFUSAL_DATES_IN_PAST = 'extra_bed_dates_in_past';

    public const string REFUSAL_STARTED = 'extra_bed_started';

    public const string REFUSAL_NIGHTS_CHARGED = 'extra_bed_nights_charged';

    public const string REFUSAL_AMOUNT_INVALID = 'amount_invalid';

    public const string REFUSAL_GUEST_NOT_IN_UNIT = 'guest_not_in_unit';

    public const string REFUSAL_FULL = 'extra_bed_full';

    public const string REFUSAL_GUESTS_NEED_BED = 'extra_bed_needed';

    public const string REFUSAL_PARTY = 'party_refused';

    private function __construct(
        public ?UnitExtraBed $bed,
        public ?string $refusal,
        public ?string $detail = null,
    ) {}

    public static function done(?UnitExtraBed $bed): self
    {
        return new self($bed, null);
    }

    public static function refused(string $refusal, ?string $detail = null): self
    {
        return new self(null, $refusal, $detail);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
