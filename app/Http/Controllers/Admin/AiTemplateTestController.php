<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AiAssistant\AnswerAiTestMessage;
use App\Actions\AiAssistant\BuildAiTestHotel;
use App\Actions\AiAssistant\DeleteAiTestChat;
use App\Actions\AiAssistant\StartAiTestChat;
use App\Data\AiAssistant\AiTemplateTestsData;
use App\Enums\AiTool;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SendAiTestMessageRequest;
use App\Models\AiTemplate;
use App\Services\AiAssistant\AiTemplateRules;
use App\Services\AiAssistant\AiTestCases;
use App\Services\AiAssistant\AiTestChats;
use App\Services\AiAssistant\AiTestDates;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Content › AI templates › Test cases. See docs/35-ai-assistant/08-ai-templates-admin.md#test-cases.
 */
class AiTemplateTestController extends Controller
{
    public function index(AiTemplate $aiTemplate, AiTemplateRules $rules, AiTestDates $dates, AiTestCases $cases): Response
    {
        $example = $dates->expand(__('Any room from {in 19 to 21 days} for 2 adults?'), now(BuildAiTestHotel::TIME_ZONE));

        return Inertia::render('admin/ai-templates/tests', [
            'template' => AiTemplateTestsData::forTemplate($aiTemplate, $rules->forTemplate($aiTemplate), $example, $cases->rows($aiTemplate)),
        ]);
    }

    /**
     * Answers one guest message of a test chat with the template's saved rules, and starts the chat on the first one.
     */
    public function send(SendAiTestMessageRequest $request, AiTemplate $aiTemplate, AiTemplateRules $rules, AiTestChats $chats, StartAiTestChat $start, AnswerAiTestMessage $answer): JsonResponse
    {
        if (blank(config('ai.eval_key'))) {
            return response()->json(['message' => __('Set AI_EVAL_OPENAI_KEY on the server to run tests.')], 409);
        }

        $chat = $request->filled('chat') ? $chats->find($request->string('chat')->toString()) : $start($request->place());

        if ($chat === null) {
            return response()->json(['message' => __('This chat was deleted. Clear it and start again.')], 409);
        }

        $result = $answer($chat, $request->string('text')->toString(), $rules->forTemplate($aiTemplate)->rules);

        if ($result === null) {
            return response()->json(['message' => __('The AI could not answer. Try again in a moment.'), 'chat' => $chat->id], 503);
        }

        return response()->json([
            'chat' => $chat->id,
            'reply' => $result['reply'],
            'tools' => array_map(fn (AiTool $tool): string => $tool->label(), $result['tools']),
        ]);
    }

    public function clear(AiTemplate $aiTemplate, string $chat, DeleteAiTestChat $delete): JsonResponse
    {
        return response()->json(['deleted' => $delete($chat)]);
    }
}
