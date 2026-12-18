<?php

namespace App\Actions\Channels;

use App\Enums\ChannelProvider;
use App\Features\ChannelManager;
use App\Models\ChannelMessageThread;
use App\Models\ChannelProperty;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use Laravel\Pennant\Feature;
use Throwable;

class SyncChannelMessages
{
    public function __construct(private ChannelDriverManager $drivers, private SyncChannelMessageThread $syncThread) {}

    /**
     * Read the account's most recently changed guest chats once and sync each one that changed since it was saved, for
     * properties with the Channel Manager on. It backs up the `message` webhook. A 403 means no property has the
     * messages app: nothing to do. One chat that fails is reported and the rest go on. Returns how many messages were
     * new. See docs/21-channels/10-guest-messages.md.
     */
    public function __invoke(): int
    {
        if (! ChannelProperty::query()->exists()) {
            return 0;
        }

        try {
            $threads = $this->drivers->forProvider(ChannelProvider::Channex)->recentMessageThreads();
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status === 403) {
                return 0;
            }

            throw $exception;
        }

        $properties = ChannelProperty::query()
            ->with('property')
            ->whereIn('external_property_id', array_filter(array_column($threads, 'property_id'), is_string(...)))
            ->get()
            ->filter(fn (ChannelProperty $channelProperty): bool => Feature::for($channelProperty->property)->active(ChannelManager::class))
            ->keyBy('external_property_id');
        $saved = ChannelMessageThread::query()->whereIn('external_thread_id', array_filter(array_column($threads, 'id'), is_string(...)))->pluck('last_message_at', 'external_thread_id');
        $count = 0;

        foreach ($threads as $thread) {
            $channelProperty = $properties->get($thread['property_id'] ?? '');
            $id = $thread['id'] ?? null;
            $changedAt = SyncChannelMessageThread::time($thread['last_message_received_at'] ?? null);

            if ($channelProperty === null || ! is_string($id) || SyncChannelMessageThread::isAirbnb((string) ($thread['provider'] ?? ''))) {
                continue;
            }

            if ($saved->has($id) && $saved->get($id) !== null && $changedAt !== null && ! $changedAt->greaterThan($saved->get($id))) {
                continue;
            }

            try {
                $count += ($this->syncThread)($channelProperty, $id, $thread);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $count;
    }
}
