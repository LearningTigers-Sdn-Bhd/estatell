<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiPlace;
use App\Models\AiThread;
use App\Models\Property;
use App\Models\Scopes\HideTestHotel;

/**
 * Start a chat with the hidden test hotel, after refreshing its dates. Chats left alone for a day are deleted
 * here. See docs/35-ai-assistant/08-ai-templates-admin.md#test-chat.
 */
class StartAiTestChat
{
    public const int KEEP_HOURS = 24;

    public function __construct(
        private readonly ReadyAiTestHotel $readyHotel,
        private readonly DeleteAiTestChat $deleteChat,
        private readonly OpenAiTestChat $openChat,
    ) {}

    public function __invoke(AiPlace $place): AiThread
    {
        $hotel = ($this->readyHotel)();
        $this->deleteOldChats($hotel);

        return ($this->openChat)($hotel, $place);
    }

    private function deleteOldChats(Property $property): void
    {
        HideTestHotel::reveal(fn () => AiThread::query()
            ->where('property_id', $property->id)
            ->where('last_message_at', '<=', now()->subHours(self::KEEP_HOURS))
            ->get()
            ->each(fn (AiThread $thread): bool => ($this->deleteChat)($thread->id)));
    }
}
