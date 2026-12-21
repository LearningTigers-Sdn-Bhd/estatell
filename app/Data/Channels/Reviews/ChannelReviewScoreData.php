<?php

namespace App\Data\Channels\Reviews;

use Spatie\LaravelData\Data;

/**
 * One score category of a review, or its average over the reviews. `score` is `0.0` to `10.0`.
 */
class ChannelReviewScoreData extends Data
{
    public function __construct(
        public string $category,
        public string $label,
        public string $score,
    ) {}
}
