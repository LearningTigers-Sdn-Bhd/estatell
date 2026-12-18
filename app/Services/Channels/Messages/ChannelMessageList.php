<?php

namespace App\Services\Channels\Messages;

use App\Data\Channels\Messages\ChannelMessageData;
use App\Data\Channels\Messages\ChannelThreadData;
use App\Data\Channels\Messages\ChannelThreadRowData;
use App\Models\ChannelMessage;
use App\Models\ChannelMessageThread;
use App\Models\Property;
use App\Services\Channels\Dashboard\ChannelNames;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * Reads a property's OTA guest chats for the OTA messages tab. See docs/21-channels/10-guest-messages.md.
 */
class ChannelMessageList
{
    public const int PER_PAGE = 25;

    public function __construct(private ChannelNames $names) {}

    /**
     * The chats, newest message first. `waiting` lists only the ones where the guest has the last word.
     *
     * @return PaginatedDataCollection<int, ChannelThreadRowData>
     */
    public function paginate(Property $property, bool $waiting, bool $withLinks): PaginatedDataCollection
    {
        $names = $this->names->byCode();

        $rows = ChannelMessageThread::query()
            ->whereBelongsTo($property)
            ->when($waiting, fn ($query) => $query->waitingForReply())
            ->with(['latestMessage', 'reservation', 'property'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (ChannelMessageThread $thread): ChannelThreadRowData => ChannelThreadRowData::fromModel($thread, $names, $withLinks));

        return ChannelThreadRowData::collect($rows, PaginatedDataCollection::class);
    }

    public function waitingCount(Property $property): int
    {
        return ChannelMessageThread::query()->whereBelongsTo($property)->waitingForReply()->count();
    }

    public function find(Property $property, int $threadId): ?ChannelMessageThread
    {
        return ChannelMessageThread::query()->whereBelongsTo($property)->find($threadId);
    }

    public function show(ChannelMessageThread $thread, bool $withLinks, bool $canReply): ChannelThreadData
    {
        $thread->loadMissing(['latestMessage', 'reservation', 'property']);

        return new ChannelThreadData(
            row: ChannelThreadRowData::fromModel($thread, $this->names->byCode(), $withLinks),
            messages: $thread->messages()->with('sentBy')->orderBy('sent_at')->orderBy('id')->get()
                ->map(fn (ChannelMessage $message): ChannelMessageData => ChannelMessageData::fromModel($message))
                ->values()
                ->all(),
            purged: $thread->text_purged_at !== null,
            canReply: $canReply && ! $thread->is_closed,
        );
    }
}
