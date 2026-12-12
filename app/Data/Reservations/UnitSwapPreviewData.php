<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * What the Swap room form shows: where the unit is now, the guests it can swap with, and after one is picked the reason
 * it cannot (`pickError`). `error` stops the form: the unit has no single room or bed for the rest of its stay.
 */
class UnitSwapPreviewData extends Data
{
    /**
     * @param  list<UnitSwapOptionData>  $options
     */
    public function __construct(
        public ?string $current,
        public bool $sellsBeds,
        public array $options,
        public ?string $error = null,
        public ?string $pickError = null,
    ) {}
}
