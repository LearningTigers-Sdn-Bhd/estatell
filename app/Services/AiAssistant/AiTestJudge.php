<?php

namespace App\Services\AiAssistant;

use App\Ai\Agents\TestReplyJudge;
use App\Models\Property;
use App\Services\Property\PropertyToday;
use Laravel\Ai\Ai;

/**
 * Asks a second model whether the last reply of a test chat meets a rule, given the property's guide and the chat so
 * far. It runs on Estatell's eval key, never a hotel's. See docs/35-ai-assistant/05-eval.md#scoring.
 */
class AiTestJudge
{
    private const string PROVIDER = 'ai-test-judge';

    public function __construct(
        private readonly AssistantInstructions $instructions,
        private readonly AiTurnCost $cost,
        private readonly PropertyToday $today,
    ) {}

    /**
     * @param  list<array{guest: string, assistant: string, tools: list<string>}>  $transcript
     * @return array{pass: bool, reason: string, micros: int}
     */
    public function verdict(Property $property, array $transcript, string $rule): array
    {
        Ai::build([...config('ai.providers.openai'), 'name' => self::PROVIDER, 'key' => (string) config('ai.eval_key')]);

        $guide = json_encode($this->instructions->knowledge($property), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $conversation = collect($transcript)->map(fn (array $turn): string => "Guest: {$turn['guest']}\n"
            .($turn['tools'] === [] ? '' : '[Assistant called: '.implode(', ', $turn['tools'])."]\n")
            ."Assistant: {$turn['assistant']}")->implode("\n\n");

        $response = TestReplyJudge::make()->prompt(
            "# Hotel guide\n\n{$guide}\n\n# Today\n\n".$this->today->date($property)->toDateString()."\n\n# Conversation\n\n{$conversation}\n\n# Rule\n\n{$rule}",
            provider: self::PROVIDER,
        );

        return [
            'pass' => (bool) $response['pass'],
            'reason' => (string) $response['reason'],
            'micros' => $this->cost->micros((string) config('ai.providers.openai.models.text.default'), $response->usage),
        ];
    }
}
