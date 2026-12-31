<?php

namespace App\Data\Registration;

use App\Models\BookingSource;
use Spatie\LaravelData\Data;

/** One booking source in the Layout tab's list of sources whose cards start without prices. */
class RegistrationCardPriceSourceData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
        public bool $isActive,
        public bool $hidesPrices,
    ) {}

    public static function fromModel(BookingSource $source): self
    {
        return new self((string) $source->id, $source->name, $source->is_active, $source->hides_card_prices);
    }
}
