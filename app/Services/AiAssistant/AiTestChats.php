<?php

namespace App\Services\AiAssistant;

use App\Models\AiThread;
use App\Models\Scopes\HideTestHotel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds a chat with the hidden test hotel. A real property's chat is never found, so the test chat cannot read, answer
 * or delete one.
 */
class AiTestChats
{
    public function find(string $chatId): ?AiThread
    {
        return HideTestHotel::reveal(fn (): ?AiThread => AiThread::query()
            ->whereKey($chatId)
            ->whereHas('property', fn (Builder $query) => $query->where('is_test_hotel', true))
            ->with('property.settings')
            ->first());
    }
}
