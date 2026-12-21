<?php

namespace App\Jobs;

use App\Actions\Channels\StoreChannelReview;
use App\Models\ChannelProperty;
use App\Services\Channels\ChannelDriverManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Reads one OTA review after the `review` or `updated_review` webhook and saves it. See docs/21-channels/11-reviews.md.
 */
class SyncChannelReviewJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public function __construct(public readonly int $channelPropertyId, public readonly string $externalReviewId) {}

    public function handle(ChannelDriverManager $drivers, StoreChannelReview $store): void
    {
        $channelProperty = ChannelProperty::query()->find($this->channelPropertyId);

        if ($channelProperty !== null) {
            $store($channelProperty, $drivers->forProvider($channelProperty->provider)->review($this->externalReviewId));
        }
    }
}
