<?php

namespace App\Actions\Channels;

use App\Models\ChannelMessage;
use App\Models\ChannelMessageThread;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PurgeChannelMessageText
{
    public const int AFTER_DAYS = 90;

    /**
     * Delete the text and guest name of OTA chats 90 days after the stay ended, or 90 days after the last message when
     * the chat has no reservation (decided 2026-12-18, as for AI chats). The thread and message rows stay, so counts
     * and times remain. Returns how many threads were purged. Running it again finds nothing more.
     * See docs/21-channels/10-guest-messages.md.
     */
    public function __invoke(): int
    {
        $cutoff = now()->subDays(self::AFTER_DAYS);

        $ids = ChannelMessageThread::query()
            ->where(fn (Builder $query) => $query->whereNotNull('guest_name')->orWhereHas('messages', fn (Builder $message) => $message->whereNotNull('body')))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $withStay) => $withStay
                    ->whereNotNull('reservation_id')
                    ->whereHas('reservation', fn (Builder $reservation) => $reservation->whereDoesntHave('units', fn (Builder $unit) => $unit->where('departure_date', '>', $cutoff->toDateString()))))
                ->orWhere(fn (Builder $noStay) => $noStay->whereNull('reservation_id')->where('last_message_at', '<=', $cutoff)))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($ids): void {
            ChannelMessage::query()->whereIn('channel_message_thread_id', $ids)->update(['body' => null]);
            ChannelMessageThread::query()->whereIn('id', $ids)->update(['guest_name' => null, 'text_purged_at' => DB::raw('coalesce(text_purged_at, now())')]);
        });

        return $ids->count();
    }
}
