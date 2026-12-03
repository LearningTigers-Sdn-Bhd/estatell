<?php

namespace App\Data\Catalogues;

use App\Enums\TaxRateType;
use App\Models\Tax;
use Spatie\LaravelData\Data;

/**
 * The fields of a tax typed in its form. `rate` is a decimal string with two places. Every field is set on save, so
 * an Action with a partial change builds the full set with `fromModel()`. `bedRate` is a flat tax's amount for a dorm
 * bed a night: null charges a bed like a room, 0 leaves dorm beds out.
 */
class TaxInputData extends Data
{
    public function __construct(
        public string $name,
        public string $code,
        public TaxRateType $rateType,
        public string $rate,
        public bool $isInclusive,
        public bool $foreignGuestsOnly,
        public bool $collectAtCheckIn,
        public bool $canBeWaived,
        public ?string $registrationNumber,
        public bool $enabled,
        public ?string $lhdnTaxType = null,
        public ?string $bedRate = null,
    ) {}

    /**
     * The tax's current values, with `enabled` replaced when given.
     */
    public static function fromModel(Tax $tax, ?bool $enabled = null): self
    {
        return new self(
            name: $tax->name,
            code: $tax->code,
            rateType: $tax->rate_type,
            rate: (string) $tax->rate,
            isInclusive: $tax->is_inclusive,
            foreignGuestsOnly: $tax->foreign_guests_only,
            collectAtCheckIn: $tax->collect_at_check_in,
            canBeWaived: $tax->can_be_waived,
            registrationNumber: $tax->registration_number,
            enabled: $enabled ?? $tax->enabled,
            lhdnTaxType: $tax->lhdn_tax_type,
            bedRate: $tax->bed_rate,
        );
    }
}
