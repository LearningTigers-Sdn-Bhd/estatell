<?php

use App\Enums\AiRuleBlockKind;
use App\Jobs\RebuildPropertyAiRulesJob;
use App\Models\AiRule;
use App\Models\AiRuleLine;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * A template with a live v1 and a saved draft, plus a property on v1.
 *
 * @return array{template: AiTemplate, live: AiRuleVersion, draft: AiRuleVersion, property: Property}
 */
function aiTemplateWithDraft(): array
{
    $template = AiTemplate::factory()->create(['name' => 'Resort']);
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $refunds = addAlwaysAiRule($live, 'Never promise a refund.', 1, locked: true);
    $draft = AiRuleVersion::factory()->forTemplate($template)->draft()->create();
    addAlwaysAiRule($draft, 'Never promise a refund or a discount.', 1, locked: true)->update(['key' => $refunds->key]);
    addAlwaysAiRule($draft, 'Keep replies short.', 2);

    $property = Property::factory()->create();
    AiRuleVersion::factory()->forProperty($property, $live)->published()->create();

    return ['template' => $template, 'live' => $live, 'draft' => $draft->fresh(), 'property' => $property];
}

test('publishing makes the draft the next version and queues a rebuild of each property on the template', function () {
    Queue::fake();
    ['template' => $template, 'draft' => $draft, 'property' => $property] = aiTemplateWithDraft();
    $elsewhere = Property::factory()->create();
    AiRuleVersion::factory()->forProperty($elsewhere, AiRuleVersion::factory()->forTemplate()->published()->create())->published()->create();

    $this->actingAs($admin = User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.publish', $template), ['draft_updated_at' => $draft->updated_at->toIso8601String()])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Resort v2 is live.']);

    $draft->refresh();
    expect($draft->number)->toBe(2)
        ->and($draft->published_by_user_id)->toBe($admin->id)
        ->and($draft->published_at)->not->toBeNull()
        ->and($template->versions()->draft()->exists())->toBeFalse();

    Queue::assertPushed(RebuildPropertyAiRulesJob::class, 1);
    Queue::assertPushed(RebuildPropertyAiRulesJob::class, fn (RebuildPropertyAiRulesJob $job): bool => $job->propertyId === $property->id);

    expect(Activity::query()->where('event', 'ai-template.published')->first()->properties->all())
        ->toMatchArray(['number' => 2, 'locked_changes' => 1, 'properties' => 1]);
});

test('the rebuild gives the property the new locked rule', function () {
    Queue::fake();
    ['template' => $template, 'draft' => $draft, 'property' => $property] = aiTemplateWithDraft();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.publish', $template), ['draft_updated_at' => $draft->updated_at->toIso8601String()]);

    app()->call([new RebuildPropertyAiRulesJob($property->id), 'handle']);

    expect(AiRuleLine::query()->where('property_id', $property->id)->pluck('text')->all())
        ->toBe(['Never promise a refund or a discount.']);
});

test('the Flow tab says how many locked rules a publish changes for how many properties', function () {
    ['template' => $template] = aiTemplateWithDraft();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.show', $template))
        ->assertInertia(fn (Assert $page) => $page
            ->where('template.propertyCount', 1)
            ->where('template.lockedChanges', 1));
});

test('publishing is refused when someone saved the draft since', function () {
    Queue::fake();
    ['template' => $template] = aiTemplateWithDraft();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.publish', $template), ['draft_updated_at' => '2026-01-01T00:00:00+00:00'])
        ->assertSessionHasErrors('draft');

    expect($template->versions()->draft()->exists())->toBeTrue();
    Queue::assertNothingPushed();
});

test('a broken flow is not published and the message names the block', function (Closure $break, string $message) {
    Queue::fake();
    ['template' => $template, 'draft' => $draft] = aiTemplateWithDraft();
    $rule = AiRule::factory()->for($draft, 'version')->create(['position' => 3]);
    $blockId = $break($rule)->id;

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.publish', $template), ['draft_updated_at' => $draft->fresh()->updated_at->toIso8601String()])
        ->assertSessionHasErrors(["block_{$blockId}" => $message]);

    expect($template->versions()->draft()->exists())->toBeTrue();
    Queue::assertNothingPushed();
})->with([
    'a when with nothing after it' => [
        fn (AiRule $rule) => addAiRuleBlock($rule, AiRuleBlockKind::When, 'asks about weddings', 'Asks about weddings'),
        '"Asks about weddings" has no next step. Connect it to a block.',
    ],
    'a block with no arrow in' => [
        function (AiRule $rule) {
            addAiRuleArrow(addAiRuleBlock($rule, AiRuleBlockKind::When, 'asks about breakfast'), addAiRuleBlock($rule, AiRuleBlockKind::Then, 'say it is at 7'));

            return addAiRuleBlock($rule, AiRuleBlockKind::Then, 'suggest breakfast', 'Suggest breakfast');
        },
        '"Suggest breakfast" is not connected. Connect it or delete it.',
    ],
    'empty wording' => [
        function (AiRule $rule) {
            $when = addAiRuleBlock($rule, AiRuleBlockKind::When, ' ', 'Asks about weddings');
            addAiRuleArrow($when, addAiRuleBlock($rule, AiRuleBlockKind::Then, 'hand over'));

            return $when;
        },
        '"Asks about weddings" has no text. Fill in "When the guest…".',
    ],
    'an if with nothing on yes' => [
        function (AiRule $rule) {
            $if = addAiRuleBlock($rule, AiRuleBlockKind::If, 'the stay is 3 nights or more', '3 nights or more');
            addAiRuleArrow(addAiRuleBlock($rule, AiRuleBlockKind::When, 'asks about prices'), $if);

            return $if;
        },
        '"3 nights or more" has no Yes step. Connect Yes to a block.',
    ],
    'a tool with no tool' => [
        function (AiRule $rule) {
            $tool = addAiRuleBlock($rule, AiRuleBlockKind::Tool, null, 'New tool');
            addAiRuleArrow(addAiRuleBlock($rule, AiRuleBlockKind::When, 'asks about prices'), $tool);

            return $tool;
        },
        'Choose a tool for "New tool".',
    ],
    'a loop' => [
        function (AiRule $rule) {
            $merge = addAiRuleBlock($rule, AiRuleBlockKind::Merge, null, 'Check again');
            $then = addAiRuleBlock($rule, AiRuleBlockKind::Then, 'ask for the dates');
            addAiRuleArrow(addAiRuleBlock($rule, AiRuleBlockKind::When, 'asks about prices'), $merge);
            addAiRuleArrow($merge, $then);
            addAiRuleArrow($then, $merge);

            return $merge;
        },
        '"Check again" leads back to itself. Remove one of the arrows.',
    ],
]);

test('publishing needs two factor and the admin role', function () {
    ['template' => $template, 'draft' => $draft] = aiTemplateWithDraft();
    config(['estatell.support_require_two_factor' => true]);
    $payload = ['draft_updated_at' => $draft->updated_at->toIso8601String()];

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.ai-templates.publish', $template), $payload)
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Two-factor required for this action.']);

    $this->actingAs(User::factory()->owner()->create())
        ->post(route('admin.ai-templates.publish', $template), $payload)
        ->assertNotFound();

    expect($template->versions()->draft()->exists())->toBeTrue();
});
