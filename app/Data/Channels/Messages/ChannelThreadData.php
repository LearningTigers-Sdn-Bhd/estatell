<?php

namespace App\Data\Channels\Messages;

use Spatie\LaravelData\Data;

/**
 * An open OTA guest chat: its row, every message, and whether the user may reply.
 */
class ChannelThreadData extends Data
{
    /**
     * @param  list<ChannelMessageData>  $messages
     */
    public function __construct(
        public ChannelThreadRowData $row,
        public array $messages,
        public bool $purged,
        public bool $canReply,
    ) {}
}
