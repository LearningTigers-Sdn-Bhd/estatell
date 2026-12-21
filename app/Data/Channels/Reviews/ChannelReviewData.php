<?php

namespace App\Data\Channels\Reviews;

use Spatie\LaravelData\Data;

/**
 * One OTA review on the Channel Manager Reviews tab. `canReply` is false once it has a reply or its window closed.
 */
class ChannelReviewData extends Data
{
    /**
     * @param  list<ChannelReviewScoreData>  $scores
     */
    public function __construct(
        public int $id,
        public string $channel,
        public ?string $guestName,
        public ?string $overallScore,
        public ?string $content,
        public array $scores,
        public ?string $reply,
        public ?string $repliedAt,
        public ?string $repliedBy,
        public ?string $replyError,
        public string $receivedAt,
        public ?string $expiresAt,
        public bool $canReply,
        public ?string $reservationReference,
        public ?string $reservationUrl,
    ) {}
}
