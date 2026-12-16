<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiOutcome;
use App\Enums\AiPlace;
use App\Enums\AiTool;
use App\Models\AiThread;
use App\Models\AiTurn;
use App\Models\AiTurnTool;
use App\Models\Scopes\HideTestHotel;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Vercel\Vercel;
use Throwable;

/**
 * Answer one message of a test chat in full, with a template's rules in place of the property's own. It uses the same
 * Actions as a guest's chat: `AnswerApiMessage` for WhatsApp, with its reply check, and `ReplyInAiThread` elsewhere. The
 * reply does not stream to the browser, because the hidden hotel is visible only inside `HideTestHotel::reveal`. Returns
 * null when the AI could not answer. See docs/35-ai-assistant/08-ai-templates-admin.md#test-chat.
 */
class AnswerAiTestMessage
{
    public function __construct(
        private readonly ReplyInAiThread $reply,
        private readonly AnswerApiMessage $answerApi,
    ) {}

    /**
     * @param  list<array{text: string, tools: list<AiTool>}>  $rules
     * @return array{reply: string, tools: list<AiTool>}|null
     */
    public function __invoke(AiThread $thread, string $message, array $rules): ?array
    {
        return HideTestHotel::reveal(function () use ($thread, $message, $rules): ?array {
            $thread->update(['last_message_at' => now()]);
            $reply = $thread->place === AiPlace::Api
                ? ($this->answerApi)($thread, $message, $rules)['reply'] ?? null
                : $this->streamed($thread, $message, $rules);
            $turn = AiTurn::query()->where('ai_thread_id', $thread->id)->with('tools')->latest('id')->first();

            if ($reply === null || $turn === null || $this->failed($turn)) {
                return null;
            }

            return ['reply' => $reply, 'tools' => array_values($turn->tools->map(fn (AiTurnTool $row): AiTool => $row->tool)->all())];
        });
    }

    /**
     * @param  list<array{text: string, tools: list<AiTool>}>  $rules
     */
    private function streamed(AiThread $thread, string $message, array $rules): ?string
    {
        $chat = Vercel::chat([['role' => 'user', 'parts' => [['type' => 'text', 'text' => $message]]]]);
        $text = '';

        try {
            foreach (($this->reply)($thread, $chat, $rules) as $event) {
                if ($event instanceof TextDelta) {
                    $text .= $event->delta;
                }
            }
        } catch (Throwable $exception) {
            // `ReplyInAiThread` has logged the turn, and reported an error the provider sent inside the stream.
            if (! $exception instanceof StreamErrorException) {
                report($exception);
            }

            return null;
        }

        return $text;
    }

    /**
     * Whether the model gave no answer. A turn where only a tool failed also counts as Failed, but it has a reply.
     */
    private function failed(AiTurn $turn): bool
    {
        return $turn->outcome === AiOutcome::Failed && $turn->tools->every(fn (AiTurnTool $row): bool => $row->succeeded);
    }
}
