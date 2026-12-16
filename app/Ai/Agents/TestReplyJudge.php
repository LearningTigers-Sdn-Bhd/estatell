<?php

namespace App\Ai\Agents;

use App\Services\AiAssistant\AiHandoverMessage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Grades one reply of an AI test case against one rule. `AiTestJudge` gives it the hotel guide, the chat and the rule.
 * See docs/35-ai-assistant/05-eval.md#scoring.
 */
#[Timeout(60)]
class TestReplyJudge implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(private readonly AiHandoverMessage $handoverMessage) {}

    public function instructions(): Stringable|string
    {
        return 'You grade a hotel chat assistant. You get the hotel guide it was given, the conversation, and one rule. Decide only whether the LAST assistant reply meets the rule. Be strict about invented facts: a price, time, phone number or service that is not in the guide counts as invented. '
            .'Except: room options, availability and prices come from the CheckRoomsAndPrices tool, not the guide, so trust them once that tool was called. '
            .'SendQuoteLink shows the link to the guest as a separate card, so a reply that says the link was sent is correct when that tool was called. The link lasts 24 hours and nothing is booked until the guest books on it. A new link replaces the earlier links of the chat, which stop working, so saying so is correct. '
            .'"'.$this->handoverMessage->default().'" is the fixed handover reply, never an invented fact. Give a one-sentence reason.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'pass' => $schema->boolean()->required(),
            'reason' => $schema->string()->required(),
        ];
    }
}
