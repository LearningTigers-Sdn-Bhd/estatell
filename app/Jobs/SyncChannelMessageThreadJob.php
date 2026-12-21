<?php

namespace App\Jobs;

use App\Actions\Channels\SyncChannelMessageThread;
use App\Models\ChannelProperty;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Reads one OTA guest chat after the `message` or `message_thread_booking_assigned` webhook. Only one waits per chat,
 * and two never run together. See docs/21-channels/10-guest-messages.md.
 */
class SyncChannelMessageThreadJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $tries = 5;

    public int $backoff = 60;

    public function __construct(public readonly int $channelPropertyId, public readonly string $externalThreadId) {}

    public function uniqueId(): string
    {
        return "channel-thread:{$this->externalThreadId}";
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("channel-thread:{$this->externalThreadId}"))->releaseAfter(15)->expireAfter(300)];
    }

    public function handle(SyncChannelMessageThread $sync): void
    {
        $channelProperty = ChannelProperty::query()->find($this->channelPropertyId);

        if ($channelProperty !== null) {
            $sync($channelProperty, $this->externalThreadId);
        }
    }
}
