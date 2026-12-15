<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AiAssistant\CreateAiTemplate;
use App\Actions\AiAssistant\DeleteAiTemplate;
use App\Actions\AiAssistant\PublishAiTemplate;
use App\Actions\AiAssistant\RestoreAiTemplateVersion;
use App\Actions\AiAssistant\SaveAiTemplateDraft;
use App\Actions\AiAssistant\SetAiTemplateStatus;
use App\Enums\AiTemplateStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PreviewAiRuleLineRequest;
use App\Http\Requests\Admin\PublishAiTemplateRequest;
use App\Http\Requests\Admin\SaveAiTemplateDraftRequest;
use App\Http\Requests\Admin\SetAiTemplateStatusRequest;
use App\Http\Requests\Admin\StoreAiTemplateRequest;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Services\AiAssistant\AiRuleInput;
use App\Services\AiAssistant\AiRuleLineBuilder;
use App\Services\AiAssistant\AiTemplateCanvas;
use App\Services\AiAssistant\AiTemplateList;
use App\Services\AiAssistant\AiTemplatePromptPreview;
use App\Services\AiAssistant\AiTemplateVersions;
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
     * Publishes the saved draft. A failed publish check comes back as errors keyed `block_{id}` or `rule_{id}`. See
     * docs/35-ai-assistant/08-ai-templates-admin.md#publishing.
     */
    public function publish(PublishAiTemplateRequest $request, AiTemplate $aiTemplate, PublishAiTemplate $publish, AiTemplateCanvas $canvas): RedirectResponse
    {
        $version = $publish($request->user(), $aiTemplate, $request->string('draft_updated_at')->toString());

        if ($version === null) {
            return back()->withErrors(['draft' => $canvas->savedFirstMessage($aiTemplate)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name v:number is live.', ['name' => $aiTemplate->name, 'number' => $version->number])]);

        return back();
    }

    /**
     * Each published version, who and when. See docs/35-ai-assistant/08-ai-templates-admin.md#versions.
     */
    public function versions(AiTemplate $aiTemplate, AiTemplateVersions $versions): Response
    {
        return Inertia::render('admin/ai-templates/versions', [
            'template' => $versions->forTemplate($aiTemplate),
        ]);
    }

    public function restore(Request $request, AiTemplate $aiTemplate, AiRuleVersion $version, RestoreAiTemplateVersion $restore): RedirectResponse
    {
        Inertia::flash('toast', $restore($request->user(), $aiTemplate, $version) === null
            ? ['type' => 'error', 'message' => __('That version cannot be restored. Reload the page and try again.')]
            : ['type' => 'success', 'message' => __('v:number copied into the draft. Guests keep the live rules until you publish.', ['number' => $version->number])]);

        return redirect()->route('admin.ai-templates.show', $aiTemplate);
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
