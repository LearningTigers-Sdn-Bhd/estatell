<?php

namespace App\Data\Channels\Reviews;

use Spatie\LaravelData\Data;

/**
 * The property's reviews at a glance: how many, the average score, how many still wait for a reply, and the average of
 * each category.
 */
class ChannelReviewSummaryData extends Data
{
    /**
     * @param  list<ChannelReviewScoreData>  $categories
     */
    public function __construct(
        public int $count,
        public ?string $average,
        public int $unanswered,
        public array $categories,
    ) {}
}
