<?php

namespace App\Data\Channels\Dashboard;

use App\Enums\Tone;
use Spatie\LaravelData\Data;

/**
 * The hotel's Channel Manager overview.
 */
class HotelOverviewData extends Data
{
    /**
     * @param  list<HotelChannelData>  $channels
     */
    public function __construct(
        public string $title,
        public string $description,
        public Tone $tone,
        public ?string $lastSentAt,
        public array $channels,
    ) {}
}
