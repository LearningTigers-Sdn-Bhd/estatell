<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AiAssistant\PickPropertyAiTemplate;
use App\Actions\AiAssistant\SavePropertyAiRulesDraft;
use App\Features\AiAssistant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PickPropertyAiTemplateRequest;
use App\Http\Requests\Admin\PreviewAiRuleLineRequest;
use App\Http\Requests\Admin\SaveAiTemplateDraftRequest;
use App\Models\Property;
use App\Services\AiAssistant\AiDraftSavedFirst;
use App\Services\AiAssistant\AiRuleInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Laravel\Pennant\Feature;

/**
 * The writes of the AI rules tab on the admin property page. Each needs the AI assistant on, like the tab.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
class PropertyAiRulesController extends Controller
{
    /**
     * The activity events that change a property's draft, for "Someone else saved first".
     */
    private const array DRAFT_EVENTS = ['ai-rules.draft-saved', 'ai-rules.template-picked'];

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
