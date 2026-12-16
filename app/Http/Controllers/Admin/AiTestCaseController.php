<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AiAssistant\BuildAiTestHotel;
use App\Actions\AiAssistant\DeleteAiTestCase;
use App\Actions\AiAssistant\DuplicateAiTestCase;
use App\Actions\AiAssistant\MoveAiTestCase;
use App\Actions\AiAssistant\SaveAiTestCase;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MoveAiTestCaseRequest;
use App\Http\Requests\Admin\PreviewAiTestDatesRequest;
use App\Http\Requests\Admin\SaveAiTestCaseRequest;
use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Services\AiAssistant\AiDraftSavedFirst;
use App\Services\AiAssistant\AiTestCases;
use App\Services\AiAssistant\AiTestChats;
use App\Services\AiAssistant\AiTestDates;
use App\Services\AiAssistant\AiTestRuns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The test cases of an AI template: the case page and the actions of the list. See docs/35-ai-assistant/08-ai-templates-admin.md#case-page.
 */
class AiTestCaseController extends Controller
{
    /**
     * A new case. `?chat=` fills it in from a test chat.
     */
    public function create(Request $request, AiTemplate $aiTemplate, AiTestCases $cases, AiTestChats $chats): Response|RedirectResponse
    {
        $chatId = $request->string('chat')->toString();
        $chat = Str::isUuid($chatId) ? $chats->find($chatId) : null;

        if ($chatId !== '' && $chat === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('That test chat was deleted. Chat again, then save it.')]);

            return redirect()->route('admin.ai-templates.tests.index', $aiTemplate);
        }

        return Inertia::render('admin/ai-templates/test-case', ['page' => $cases->createPage($aiTemplate, $chat)]);
    }

    public function edit(AiTemplate $aiTemplate, AiTestCase $testCase, AiTestCases $cases): Response
    {
        return Inertia::render('admin/ai-templates/test-case', ['page' => $cases->editPage($aiTemplate, $testCase)]);
    }

    public function store(SaveAiTestCaseRequest $request, AiTemplate $aiTemplate, SaveAiTestCase $save): RedirectResponse
    {
        $save($request->user(), $aiTemplate, null, null, $request->testCase());

        return $this->saved($aiTemplate);
    }

    public function update(SaveAiTestCaseRequest $request, AiTemplate $aiTemplate, AiTestCase $testCase, SaveAiTestCase $save, AiDraftSavedFirst $savedFirst): RedirectResponse
    {
        if ($save($request->user(), $aiTemplate, $testCase, $request->input('updated_at'), $request->testCase()) === null) {
            return back()->withErrors(['saved_first' => $savedFirst->message($testCase, ['ai-test-case.saved'], isTestCase: true)]);
        }

        return $this->saved($aiTemplate);
    }

    public function duplicate(Request $request, AiTemplate $aiTemplate, AiTestCase $testCase, DuplicateAiTestCase $duplicate): RedirectResponse
    {
        $copy = $duplicate($request->user(), $testCase);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $copy->name])]);

        return back();
    }

    public function move(MoveAiTestCaseRequest $request, AiTemplate $aiTemplate, AiTestCase $testCase, MoveAiTestCase $move): RedirectResponse
    {
        if (! $move($request->user(), $testCase, $request->isUp())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('That case cannot move further. Reload the page and try again.')]);
        }

        return back();
    }

    public function destroy(Request $request, AiTemplate $aiTemplate, AiTestCase $testCase, DeleteAiTestCase $delete): RedirectResponse
    {
        $delete($request->user(), $testCase);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $testCase->name])]);

        return back();
    }

    /**
     * What the case did on its last run, for View chat.
     */
    public function chat(AiTemplate $aiTemplate, AiTestCase $testCase, AiTestRuns $runs): JsonResponse
    {
        $chat = $runs->chat($aiTemplate, $testCase);
        abort_if($chat === null, 404);

        return response()->json($chat);
    }

    /**
     * What a text with date tokens says today, and whether it has a date that will pass. Saves nothing.
     */
    public function previewDates(PreviewAiTestDatesRequest $request, AiTemplate $aiTemplate, AiTestDates $dates): JsonResponse
    {
        $text = $request->string('text')->toString();

        return response()->json([
            'written' => $dates->expand($text, now(BuildAiTestHotel::TIME_ZONE)),
            'hasFixedDate' => $dates->hasFixedDate($text),
        ]);
    }

    private function saved(AiTemplate $template): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Test case saved.')]);

        return redirect()->route('admin.ai-templates.tests.index', $template);
    }
}
