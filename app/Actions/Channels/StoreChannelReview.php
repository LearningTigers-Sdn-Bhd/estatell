<?php

namespace App\Actions\Channels;

use App\Models\ChannelBookingRevision;
use App\Models\ChannelProperty;
use App\Models\ChannelReview;
use Illuminate\Support\Facades\DB;

class StoreChannelReview
{
    /**
     * Save a review as the channel manager has it now: a new one is added, a known one is updated (its reply, a late
     * guest name). The raw review is kept in `payload`. An Airbnb review is skipped (decided 2026-12-18). The review is
     * linked to the reservation of the OTA booking code. Returns the review, or null when skipped.
     * See docs/21-channels/11-reviews.md.
     *
     * @param  array<string, mixed>  $review  The review as the provider gives it, with its `id`
     */
    public function __invoke(ChannelProperty $channelProperty, array $review): ?ChannelReview
    {
        $id = $review['id'] ?? null;
        $ota = (string) ($review['ota'] ?? '');

        if (! is_string($id) || SyncChannelMessageThread::isAirbnb($ota)) {
            return null;
        }

        return DB::transaction(function () use ($channelProperty, $review, $id, $ota): ChannelReview {
            $saved = ChannelReview::query()->lockForUpdate()->firstOrNew(['external_review_id' => $id]);
            $code = filled($review['ota_reservation_id'] ?? null) ? (string) $review['ota_reservation_id'] : null;
            $reply = filled($review['reply'] ?? null) ? (string) $review['reply'] : null;
            $score = $review['overall_score'] ?? $review['ota_overall_score'] ?? null;

            $saved->fill([
                'property_id' => $channelProperty->property_id,
                'channel_property_id' => $channelProperty->id,
                'ota' => $ota,
                'ota_reservation_code' => $code,
                'reservation_id' => $saved->reservation_id ?? $this->reservationId($channelProperty, $code),
                'guest_name' => self::text($review['guest_name'] ?? $review['reviewer_name'] ?? null) ?? $saved->guest_name,
                'overall_score' => is_numeric($score) ? number_format((float) $score, 1, '.', '') : null,
                'content' => self::text($review['content'] ?? null),
                'reply' => $reply ?? $saved->reply,
                'replied_at' => $reply === null ? $saved->replied_at : ($saved->replied_at ?? SyncChannelMessageThread::time($review['reply_sent_at'] ?? null) ?? now()),
                'reply_error' => self::text($review['reply_error'] ?? null),
                'received_at' => SyncChannelMessageThread::time($review['received_at'] ?? $review['inserted_at'] ?? null) ?? now(),
                'expires_at' => SyncChannelMessageThread::time($review['expired_at'] ?? null),
                'payload' => $review,
            ])->save();

            return $saved;
        });
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function reservationId(ChannelProperty $channelProperty, ?string $otaReservationCode): ?int
    {
        if ($otaReservationCode === null) {
            return null;
        }

        return ChannelBookingRevision::query()
            ->where('channel_property_id', $channelProperty->id)
            ->where('payload->ota_reservation_code', $otaReservationCode)
            ->whereNotNull('reservation_id')
            ->latest('id')
            ->value('reservation_id');
    }
}
