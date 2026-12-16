<?php

namespace App\Actions\AiAssistant;

use App\Models\AiThread;
use App\Models\Scopes\HideTestHotel;
use App\Services\AiAssistant\AiTestChats;
use Illuminate\Support\Facades\DB;

/**
 * Delete a chat with the test hotel: its messages, its log and the thread. Returns false, deleting nothing, for a chat
 * that is gone or belongs to a real property.
 */
class DeleteAiTestChat
{
    public function __construct(private readonly AiTestChats $chats) {}

    public function __invoke(string $chatId): bool
    {
        return HideTestHotel::reveal(fn (): bool => DB::transaction(function () use ($chatId): bool {
            $thread = $this->chats->find($chatId);

            if ($thread === null) {
                return false;
            }

            DB::table((string) config('ai.conversations.tables.messages', 'agent_conversation_messages'))->where('conversation_id', $thread->agent_conversation_id)->delete();
            DB::table((string) config('ai.conversations.tables.conversations', 'agent_conversations'))->where('id', $thread->agent_conversation_id)->delete();

            return AiThread::query()->whereKey($thread->id)->delete() === 1;
        }));
    }
}
