<?php

namespace App\Actions\Channels;

use App\Models\ChannelReview;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Illuminate\Support\Facades\DB;

class ReplyToChannelReview
{
    public function __construct(private ChannelDriverManager $drivers, private StoreChannelReview $store) {}

    /**
     * Send the hotel's public reply to an OTA review through the channel manager and keep it with the staff member.
     * A review that has a reply or whose reply window has closed is refused before the call: the OTAs take one reply.
     * See docs/21-channels/11-reviews.md.
     */
    public function __invoke(User $actor, ChannelReview $review, string $text): ChannelActionResult
    {
        if ($review->reply !== null) {
            return ChannelActionResult::failed(__('This review already has a reply.'));
        }

        if ($review->expires_at !== null && $review->expires_at->isPast()) {
            return ChannelActionResult::failed(__('The OTA no longer takes a reply to this review.'));
        }

        $text = trim($text);
        $review->loadMissing('channelProperty');

        try {
            $answer = $this->drivers->forProvider($review->channelProperty->provider)->replyToReview($review->external_review_id, $text);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::fromProviderFailure($exception, __('The OTA did not take the reply. Reply on the OTA extranet instead.'));
        }

        DB::transaction(function () use ($actor, $review, $text, $answer): void {
            $review->forceFill([
                'reply' => filled($answer['reply'] ?? null) ? (string) $answer['reply'] : $text,
                'replied_at' => now(),
                'replied_by_user_id' => $actor->id,
                'reply_error' => null,
            ])->save();

            activity()
                ->performedOn($review->property)
                ->causedBy($actor)
                ->event('channel.review_replied')
                ->withProperties(['property_id' => $review->property_id, 'review_id' => $review->id])
                ->log('OTA review replied');
        });

        return ChannelActionResult::ok(__('Reply sent. The OTA shows it after its own check.'));
    }
}
