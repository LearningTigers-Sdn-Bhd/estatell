<?php

namespace App\Actions\Channels;

use App\Enums\ChannelProvider;
use App\Features\ChannelManager;
use App\Models\ChannelProperty;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use Laravel\Pennant\Feature;

class SyncChannelReviews
{
    public function __construct(private ChannelDriverManager $drivers, private StoreChannelReview $store) {}

    /**
     * Read the account's 100 newest reviews once and save each one of a property with the Channel Manager on. It backs
     * up the `review` and `updated_review` webhooks. A 403 means no property has the messages app. Returns how many
     * reviews were saved. See docs/21-channels/11-reviews.md.
     */
    public function __invoke(): int
    {
        if (! ChannelProperty::query()->exists()) {
            return 0;
        }

        try {
            $reviews = $this->drivers->forProvider(ChannelProvider::Channex)->recentReviews();
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status === 403) {
                return 0;
            }

            throw $exception;
        }

        $properties = ChannelProperty::query()
            ->with('property')
            ->whereIn('external_property_id', array_filter(array_column($reviews, 'property_id'), is_string(...)))
            ->get()
            ->filter(fn (ChannelProperty $channelProperty): bool => Feature::for($channelProperty->property)->active(ChannelManager::class))
            ->keyBy('external_property_id');
        $count = 0;

        foreach ($reviews as $review) {
            $channelProperty = $properties->get($review['property_id'] ?? '');

            if ($channelProperty !== null && ($this->store)($channelProperty, $review) !== null) {
                $count++;
            }
        }

        return $count;
    }
}
