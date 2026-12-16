<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTestLineKind;
use App\Enums\AiTool;
use App\Models\AiTestCase;
use App\Models\AiThread;
use App\Models\AiTurn;
use App\Models\Scopes\HideTestHotel;
use App\Services\AiAssistant\AiTestAttempt;
use App\Services\AiAssistant\AiTestCaseTurns;
use App\Services\AiAssistant\AiTestChecks;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * Plays an AI test case once on the hidden test hotel and leaves nothing behind: it sends each guest message as the test
 * chat does, checks the reply, and rolls back all it wrote. It stops at the first reply that fails, as the Pest eval
 * does. The hotel must be ready (`ReadyAiTestHotel`), because a refresh here would make the cases wait for each other.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#running.
 */
class PlayAiTestCase
{
    public function __construct(
        private readonly SetAiTestHotelChanges $setChanges,
        private readonly OpenAiTestChat $openChat,
        private readonly AnswerAiTestMessage $answer,
        private readonly AiTestCaseTurns $turns,
        private readonly AiTestChecks $checks,
    ) {}

    /**
     * @param  list<array{text: string, tools: list<AiTool>}>  $rules
     */
    public function __invoke(AiTestCase $case, array $rules): AiTestAttempt
    {
        return HideTestHotel::reveal(function () use ($case, $rules): AiTestAttempt {
            DB::beginTransaction();

            try {
                return $this->play($case, $rules);
            } finally {
                DB::rollBack();
            }
        });
    }

    /**
     * @param  list<array{text: string, tools: list<AiTool>}>  $rules
     */
    private function play(AiTestCase $case, array $rules): AiTestAttempt
    {
        $hotel = ReadyAiTestHotel::find() ?? throw new LogicException('The AI test hotel is not built.');
        ($this->setChanges)($hotel, $case->teen_age_group, $case->max_quote_rooms);
        $thread = ($this->openChat)($hotel, $case->place);
        $lines = [];
        $transcript = [];
        $judgeMicros = 0;

        foreach ($this->turns->forCase($case, now(BuildAiTestHotel::TIME_ZONE)) as $turn) {
            $lines[] = ['kind' => AiTestLineKind::Guest, 'text' => $turn->message, 'passed' => null];
            $answer = ($this->answer)($thread, $turn->message, $rules);

            if ($answer === null) {
                return new AiTestAttempt(null, $lines, null, $this->replyMicros($thread) + $judgeMicros);
            }

            $tools = array_map(fn (AiTool $tool): string => $tool->value, $answer['tools']);
            $transcript[] = ['guest' => $turn->message, 'assistant' => $answer['reply'], 'tools' => $tools];

            foreach ($tools as $tool) {
                $lines[] = ['kind' => AiTestLineKind::Tool, 'text' => $tool, 'passed' => null];
            }

            $lines[] = ['kind' => AiTestLineKind::Reply, 'text' => $answer['reply'], 'passed' => null];

            try {
                $result = $this->checks->check($hotel, $turn, $transcript);
            } catch (Throwable $exception) {
                // The judge is an AI too. A judge that does not answer says nothing about the rules.
                report($exception);

                return new AiTestAttempt(null, $lines, null, $this->replyMicros($thread) + $judgeMicros);
            }

            $judgeMicros += $result->verdict['micros'] ?? 0;

            foreach ($result->checks as $check) {
                $lines[] = ['kind' => AiTestLineKind::Check, 'text' => $check['reason'], 'passed' => $check['passed']];
            }

            if (! $result->passed()) {
                return new AiTestAttempt(false, $lines, $result->failures()[0], $this->replyMicros($thread) + $judgeMicros);
            }
        }

        return new AiTestAttempt(true, $lines, null, $this->replyMicros($thread) + $judgeMicros);
    }

    private function replyMicros(AiThread $thread): int
    {
        return (int) AiTurn::query()->where('ai_thread_id', $thread->id)->sum('cost_micros');
    }
}
