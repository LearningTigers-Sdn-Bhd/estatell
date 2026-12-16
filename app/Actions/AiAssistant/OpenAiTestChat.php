<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiChannel;
use App\Enums\AiPlace;
use App\Enums\AiThreadStatus;
use App\Models\AiThread;
use App\Models\Property;
use App\Models\ReservationUnit;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\ConversationStore;

/**
 * Open an empty chat with the AI test hotel, for the test chat and for each run of a test case. Each chat has its own
 * thread, also on the stay page, so two admins never share one: `OpenAiThread` would give them the stay's one thread.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#test-chat.
 */
class OpenAiTestChat
{
    public function __construct(private readonly ConversationStore $conversations) {}

    public function __invoke(Property $hotel, AiPlace $place): AiThread
    {
        return DB::transaction(fn (): AiThread => AiThread::query()->forceCreate([
            'property_id' => $hotel->id,
            'place' => $place,
            'status' => AiThreadStatus::Open,
            'agent_conversation_id' => $this->conversations->storeConversation(null, null, $place->label()),
            'reservation_unit_id' => $place === AiPlace::ConciergeStay ? ReservationUnit::query()->where('property_id', $hotel->id)->valueOrFail('id') : null,
            'channel' => $place === AiPlace::Api ? AiChannel::WhatsApp : null,
            'last_message_at' => now(),
        ]));
    }
}
