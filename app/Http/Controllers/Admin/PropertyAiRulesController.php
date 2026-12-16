<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AiAssistant\ApplyAiTemplateUpdate;
use App\Actions\AiAssistant\BuildPropertyAiRules;
use App\Actions\AiAssistant\PickPropertyAiTemplate;
use App\Actions\AiAssistant\PublishPropertyAiRules;
use App\Actions\AiAssistant\RestorePropertyAiRulesVersion;
use App\Actions\AiAssistant\SavePropertyAiRulesDraft;
use App\Features\AiAssistant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApplyAiTemplateUpdateRequest;
use App\Http\Requests\Admin\PickPropertyAiTemplateRequest;
use App\Http\Requests\Admin\PreviewAiRuleLineRequest;
use App\Http\Requests\Admin\PublishAiTemplateRequest;
use App\Http\Requests\Admin\SaveAiTemplateDraftRequest;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Services\AiAssistant\AiDraftSavedFirst;
use App\Services\AiAssistant\AiRuleInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Pennant\Feature;

/**
 * The writes of the AI rules tab on the admin property page. Each needs the AI assistant on, like the tab.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class PropertyAiRulesController extends Controller
{
    /**
     * The activity events that change or publish a property's draft, for "Someone else saved first".
     */
    private const array DRAFT_EVENTS = ['ai-rules.draft-saved', 'ai-rules.template-picked', 'ai-rules.restored', 'ai-rules.update-applied', 'ai-rules.published'];

    public function saveDraft(SaveAiTemplateDraftRequest $request, Property $property, SavePropertyAiRulesDraft $saveDraft, AiDraftSavedFirst $savedFirst): RedirectResponse
    {
        $this->ensureAiAssistant($property);

        $draft = $saveDraft($request->user(), $property, $request->input('draft_updated_at'), $request->canvasRules());

        if ($draft === null) {
            return back()->withErrors(['draft' => $savedFirst->message($property, self::DRAFT_EVENTS)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft saved. Guests still get the live rules.')]);

        return back();
    }

    public function pickTemplate(PickPropertyAiTemplateRequest $request, Property $property, PickPropertyAiTemplate $pickTemplate): RedirectResponse
    {
        $this->ensureAiAssistant($property);

        $template = $request->template();

        if (! $pickTemplate($request->user(), $property, $template, $request->input('draft_updated_at'))) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The template was not changed. Reload and try again.')]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The draft now uses :name. Guests still get the live rules.', ['name' => $template->name])]);

        return back();
    }

    /**
     * Takes the ticked rules of a template update into the draft.
     */
    public function applyUpdate(ApplyAiTemplateUpdateRequest $request, Property $property, ApplyAiTemplateUpdate $apply): RedirectResponse
    {
        $this->ensureAiAssistant($property);

        Inertia::flash('toast', $apply($request->user(), $property, $request->input('draft_updated_at'), $request->tickedKeys())
            ? ['type' => 'success', 'message' => __('The update is in the draft. Guests still get the live rules until you publish.')]
            : ['type' => 'error', 'message' => __('The update was not applied. Reload and try again.')]);

        return back();
    }

    /**
     * Publishes the draft and builds the lines at once. A failed build keeps the old lines: "Rules not updated".
     */
    public function publish(PublishAiTemplateRequest $request, Property $property, PublishPropertyAiRules $publish, AiDraftSavedFirst $savedFirst): RedirectResponse
    {
        $this->ensureAiAssistant($property);

        $version = $publish($request->user(), $property, $request->string('draft_updated_at')->toString());

        if ($version === null) {
            return back()->withErrors(['draft' => $savedFirst->message($property, self::DRAFT_EVENTS)]);
        }

        Inertia::flash('toast', $version->build_failed_at === null
            ? ['type' => 'success', 'message' => __(':name v:number is live.', ['name' => $property->name, 'number' => $version->number])]
            : ['type' => 'error', 'message' => __('v:number is published, but the rules were not updated. Guests still get the old rules.', ['number' => $version->number])]);

        return back();
    }

    /**
     * Try again after "Rules not updated": builds the live rules' lines again.
     */
    public function rebuild(Property $property, BuildPropertyAiRules $build): RedirectResponse
    {
        $this->ensureAiAssistant($property);

        Inertia::flash('toast', $build($property)
            ? ['type' => 'success', 'message' => __('Rules updated. Guests get the live rules.')]
            : ['type' => 'error', 'message' => __('The rules were still not updated. Guests still get the old rules.')]);

        return back();
    }

    /**
     * Copies a published version into the draft.
     */
    public function restore(Request $request, Property $property, AiRuleVersion $version, RestorePropertyAiRulesVersion $restore): RedirectResponse
    {
        $this->ensureAiAssistant($property);

        Inertia::flash('toast', $restore($request->user(), $property, $version) === null
            ? ['type' => 'error', 'message' => __('That version cannot be restored. Reload the page and try again.')]
            : ['type' => 'success', 'message' => __('v:number copied into the draft. Guests keep the live rules until you publish.', ['number' => $version->number])]);

        return back();
    }

    /**
     * "The AI will read" while typing. Nothing is saved.
     */
    public function previewLine(PreviewAiRuleLineRequest $request, Property $property, AiRuleInput $input): JsonResponse
    {
        $this->ensureAiAssistant($property);

        return response()->json(['line' => $input->previewLine($request->canvasRule())]);
    }

    private function ensureAiAssistant(Property $property): void
    {
        abort_unless(Feature::for($property)->active(AiAssistant::class), 404);
    }
}
