<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiChannel;
use App\Enums\AiPlace;
use App\Enums\AiThreadStatus;
use App\Models\AiThread;
use App\Models\Property;
use App\Models\Scopes\HideTestHotel;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\ConversationStore;

/**
 * Start a chat with the hidden test hotel, after refreshing its dates. Each chat has its own thread, also on the stay
 * page, so two admins never share one: `OpenAiThread` would give them the stay's one thread. Chats left alone for a day
 * are deleted here. See docs/35-ai-assistant/08-ai-templates-admin.md#test-chat.
 */
class StartAiTestChat
{
    public const int KEEP_HOURS = 24;

    public function __construct(
        private readonly BuildAiTestHotel $buildHotel,
        private readonly DeleteAiTestChat $deleteChat,
        private readonly ConversationStore $conversations,
    ) {}

    public function __invoke(AiPlace $place): AiThread
    {
        $hotel = ($this->buildHotel)(now(BuildAiTestHotel::TIME_ZONE)->startOfDay());
        $this->deleteOldChats($hotel->property);

        return DB::transaction(fn (): AiThread => AiThread::query()->forceCreate([
            'property_id' => $hotel->property->id,
            'place' => $place,
            'status' => AiThreadStatus::Open,
            'agent_conversation_id' => $this->conversations->storeConversation(null, null, $place->label()),
            'reservation_unit_id' => $place === AiPlace::ConciergeStay ? $hotel->stay->id : null,
            'channel' => $place === AiPlace::Api ? AiChannel::WhatsApp : null,
            'last_message_at' => now(),
        ]));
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
