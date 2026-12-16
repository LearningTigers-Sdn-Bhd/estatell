<?php

namespace App\Services\AiAssistant;

use App\Enums\AiTool;
use App\Models\AiThread;

/**
 * The tools one chat has: its place's tools, without a tool whose capability scope is off for the property. The agent
 * gets these tools, and the instructions leave out a rule whose tool is not here, so the two cannot disagree.
 * See docs/35-ai-assistant/02-agent-and-tools.md#the-agent.
 */
class AiChatTools
{
    public function __construct(private readonly AiScopes $scopes) {}

    /**
     * @return list<AiTool>
     */
    public function for(AiThread $thread): array
    {
        $property = $thread->property;

        return array_values(array_filter(
            $thread->place->tools(),
            fn (AiTool $tool): bool => $tool->scope() === null || $this->scopes->isOn($property, $tool->scope()),
        ));
    }
}
