<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AiAssistant\CreateAiTemplate;
use App\Actions\AiAssistant\DeleteAiTemplate;
use App\Actions\AiAssistant\SaveAiTemplateDraft;
use App\Actions\AiAssistant\SetAiTemplateStatus;
use App\Enums\AiTemplateStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PreviewAiRuleLineRequest;
use App\Http\Requests\Admin\SaveAiTemplateDraftRequest;
use App\Http\Requests\Admin\SetAiTemplateStatusRequest;
use App\Http\Requests\Admin\StoreAiTemplateRequest;
use App\Models\AiTemplate;
use App\Services\AiAssistant\AiRuleInput;
use App\Services\AiAssistant\AiRuleLineBuilder;
use App\Services\AiAssistant\AiTemplateCanvas;
use App\Services\AiAssistant\AiTemplateList;
use App\Services\AiAssistant\AiTemplatePromptPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * Admin › Content › AI templates. See docs/35-ai-assistant/08-ai-templates-admin.md#the-list.
 */
class AiTemplateController extends Controller
{
    public function index(AiTemplateList $list): Response
    {
        return Inertia::render('admin/ai-templates/index', [
            'templates' => $list->rows(),
            'copyOptions' => $list->copyOptions(),
            'statusOptions' => AiTemplateStatus::options(),
        ]);
    }

    public function show(AiTemplate $aiTemplate, AiTemplateCanvas $canvas): Response
    {
        return Inertia::render('admin/ai-templates/show', [
            'template' => $canvas->forTemplate($aiTemplate),
        ]);
    }

    /**
     * The whole prompt the template gives, per chat channel. See docs/35-ai-assistant/08-ai-templates-admin.md#prompt-preview.
     */
    public function preview(AiTemplate $aiTemplate, AiTemplatePromptPreview $preview): Response
    {
        return Inertia::render('admin/ai-templates/preview', [
            'template' => $preview->forTemplate($aiTemplate),
        ]);
    }

    public function saveDraft(SaveAiTemplateDraftRequest $request, AiTemplate $aiTemplate, SaveAiTemplateDraft $saveDraft, AiTemplateCanvas $canvas): RedirectResponse
    {
        $draft = $saveDraft($request->user(), $aiTemplate, $request->input('draft_updated_at'), $request->canvasRules());

        if ($draft === null) {
            return back()->withErrors(['draft' => $canvas->savedFirstMessage($aiTemplate)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft saved. Guests still get the live rules.')]);

        return back();
    }

    /**
     * The line the AI would read for one rule as it is on the canvas. Saves nothing.
     */
    public function previewLine(PreviewAiRuleLineRequest $request, AiRuleInput $input, AiRuleLineBuilder $builder): JsonResponse
    {
        $rule = $request->canvasRule();

        if ($input->problems($rule) !== []) {
            return response()->json(['line' => null]);
        }

        try {
            return response()->json(['line' => $builder->line($input->toRule($rule))]);
        } catch (LogicException) {
            return response()->json(['line' => null]);
        }
    }

    public function store(StoreAiTemplateRequest $request, CreateAiTemplate $createAiTemplate): RedirectResponse
    {
        $template = $createAiTemplate($request->user(), $request->string('name')->toString(), $request->source());

        Inertia::flash('toast', $template === null
            ? ['type' => 'error', 'message' => __('That template has no published rules to copy. Pick another one.')]
            : ['type' => 'success', 'message' => __(':name added as a draft.', ['name' => $template->name])]);

        return back();
    }

    public function status(SetAiTemplateStatusRequest $request, AiTemplate $aiTemplate, SetAiTemplateStatus $setAiTemplateStatus): RedirectResponse
    {
        Inertia::flash('toast', $setAiTemplateStatus($request->user(), $aiTemplate, $request->status())
            ? ['type' => 'success', 'message' => __('Template saved.')]
            : ['type' => 'error', 'message' => __('That change did not apply. Reload the page and try again.')]);

        return back();
    }

    public function destroy(Request $request, AiTemplate $aiTemplate, DeleteAiTemplate $deleteAiTemplate): RedirectResponse
    {
        Inertia::flash('toast', $deleteAiTemplate($request->user(), $aiTemplate)
            ? ['type' => 'success', 'message' => __(':name deleted.', ['name' => $aiTemplate->name])]
            : ['type' => 'error', 'message' => __(':name was not deleted. It is Default or properties use it.', ['name' => $aiTemplate->name])]);

        return back();
    }
}
