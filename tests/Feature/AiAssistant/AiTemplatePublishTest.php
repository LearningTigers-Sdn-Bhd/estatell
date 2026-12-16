<?php

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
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

test('a broken flow is not published and the message names the block or rule', function (Closure $break, string $message) {
    Queue::fake();
    ['template' => $template, 'draft' => $draft] = aiTemplateWithDraft();
    $rule = AiRule::factory()->for($draft, 'version')->forQuestion('asks about prices')->create(['position' => 3]);
    $key = $break($rule);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.publish', $template), ['draft_updated_at' => $draft->fresh()->updated_at->toIso8601String()])
        ->assertSessionHasErrors([$key => $message]);

    expect($template->versions()->draft()->exists())->toBeTrue();
    Queue::assertNothingPushed();
})->with([
    'a rule with nothing after its trigger' => [
        fn (AiRule $rule) => "rule_{$rule->id}",
        '"asks about prices" has no next step. Connect it to a block.',
    ],
    'a when rule with no question' => [
        function (AiRule $rule) {
            $rule->update(['question' => ' ']);
            startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, 'hand over'));

            return "rule_{$rule->id}";
        },
        'A When rule has no question. Fill in "When the guest…".',
    ],
    'a block with no arrow in' => [
        function (AiRule $rule) {
            startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say it is at 7'));

            return 'block_'.addAiRuleBlock($rule, AiRuleBlockKind::Step, 'suggest breakfast', 'Suggest breakfast')->id;
        },
        '"Suggest breakfast" is not connected. Connect it or delete it.',
    ],
    'empty wording' => [
        fn (AiRule $rule) => 'block_'.startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, ' ', 'Suggest breakfast'))->id,
        '"Suggest breakfast" has no text. Fill in "The AI should…".',
    ],
    'an if with nothing on yes' => [
        fn (AiRule $rule) => 'block_'.startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the stay is 3 nights or more', '3 nights or more'))->id,
        '"3 nights or more" has no Yes step. Connect Yes to a block.',
    ],
    'an if whose yes goes straight to a merge' => [
        function (AiRule $rule) {
            $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the stay is 3 nights or more', '3 nights or more'));
            $else = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say the usual price');
            $merge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
            addAiRuleArrow($if, $merge, 'yes');
            addAiRuleArrow($if, $else, 'else');
            addAiRuleArrow($else, $merge);

            return "block_{$if->id}";
        },
        '"3 nights or more" has no step on Yes. Add a block between Yes and the Merge.',
    ],
    'branches that end at different merges' => [
        function (AiRule $rule) {
            $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the stay is 3 nights or more', '3 nights or more'));

            foreach (['yes', 'else'] as $exit) {
                $step = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say the price');
                addAiRuleArrow($if, $step, $exit);
                addAiRuleArrow($step, addAiRuleBlock($rule, AiRuleBlockKind::Merge));
            }

            return "block_{$if->id}";
        },
        'The branches of "3 nights or more" end at different Merge blocks. Connect them to the same Merge.',
    ],
    'a rule with only a merge' => [
        function (AiRule $rule) {
            startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Merge));

            return "rule_{$rule->id}";
        },
        'This rule has no step. Add a block after the Merge.',
    ],
    'a tool with no tool' => [
        fn (AiRule $rule) => 'block_'.startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Tool, null, 'New tool'))->id,
        'Choose a tool for "New tool".',
    ],
    'a need with nothing to ask' => [
        function (AiRule $rule) {
            $need = startAiRuleAt(addAiNeedBlock($rule, [], 'Ask first'));
            addAiRuleArrow($need, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say the price'));

            return "block_{$need->id}";
        },
        '"Ask first" has nothing to ask. Add a detail or delete it.',
    ],
    'a loop' => [
        function (AiRule $rule) {
            $merge = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Merge, null, 'Check again'));
            $step = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'ask for the dates');
            addAiRuleArrow($merge, $step);
            addAiRuleArrow($step, $merge);

            return "block_{$merge->id}";
        },
        '"Check again" leads back to itself. Remove one of the arrows.',
    ],
]);

test('a need with no details of its own publishes when the tool after it has some', function () {
    Queue::fake();
    ['template' => $template, 'draft' => $draft] = aiTemplateWithDraft();
    $rule = AiRule::factory()->for($draft, 'version')->forQuestion('asks for a room')->create(['position' => 3]);
    $need = startAiRuleAt(addAiNeedBlock($rule));
    addAiRuleArrow($need, addAiToolBlock($rule, AiTool::CheckRoomsAndPrices));

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.publish', $template), ['draft_updated_at' => $draft->fresh()->updated_at->toIso8601String()])
        ->assertSessionHasNoErrors();

    expect($template->versions()->draft()->exists())->toBeFalse();
});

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
