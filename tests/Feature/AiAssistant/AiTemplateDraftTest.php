<?php

use App\Enums\AiRuleBlockKind;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use App\Services\AiAssistant\AiRuleLineBuilder;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * A template with a live v1: a locked Always rule, and a When rule of IF then Step.
 *
 * @return array{template: AiTemplate, live: AiRuleVersion, always: AiRule, when: AiRule}
 */
function aiTemplateWithLiveRules(): array
{
    $template = AiTemplate::factory()->create(['name' => 'Resort']);
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $always = addAlwaysAiRule($live, 'keep replies short', 1, locked: true);
    $when = AiRule::factory()->for($live, 'version')->forQuestion('asks about weddings')->create(['position' => 2]);
    $if = startAiRuleAt(addAiRuleBlock($when, AiRuleBlockKind::If, 'the date is within 30 days', '30 days'));
    addAiRuleArrow($if, addAiRuleBlock($when, AiRuleBlockKind::Step, 'hand over', 'Hand over'), 'yes');

    return ['template' => $template, 'live' => $live, 'always' => $always, 'when' => $when];
}

test('the first save makes a draft from the live rules with the edits, and leaves the live version alone', function () {
    ['template' => $template, 'live' => $live, 'when' => $when] = aiTemplateWithLiveRules();
    $rules = aiCanvasRules($live);
    $rules[1]['question'] = 'asks about a wedding or an event';
    $rules[1]['blocks'][0]['x'] = 300;
    $rules[1]['is_locked'] = true;

    $this->actingAs($admin = User::factory()->admin()->withTwoFactor()->create())
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => $rules])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Draft saved. Guests still get the live rules.']);

    $draft = $template->versions()->draft()->with('rules.blocks')->sole();
    $editedRule = $draft->rules[1];

    expect($draft->rules->pluck('key')->all())->toBe([$live->rules[0]->key, $when->key])
        ->and($editedRule->is_locked)->toBeTrue()
        ->and($editedRule->question)->toBe('asks about a wedding or an event')
        ->and($editedRule->blocks[0]->x)->toBe(300)
        ->and($editedRule->connections()->pluck('exit')->all())->toBe(['start', 'yes'])
        ->and($live->refresh()->rules[1]->question)->toBe('asks about weddings')
        ->and(Activity::query()->where('event', 'ai-template.draft-saved')->sole()->causer_id)->toBe($admin->id);
});

test('a later save replaces the draft', function () {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $this->actingAs($admin)->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)]);
    $draft = $template->versions()->draft()->sole();
    $rules = aiCanvasRules($draft);
    $rules[0]['blocks'][0]['wording'] = 'keep every reply under 80 words';

    $this->travel(1)->minutes();
    $this->actingAs($admin)
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => $draft->updated_at->toIso8601String(), 'rules' => $rules])
        ->assertSessionHasNoErrors();

    expect($template->versions()->draft()->sole()->id)->toBe($draft->id)
        ->and(AiRule::query()->where('ai_rule_version_id', $draft->id)->count())->toBe(2)
        ->and(AiRuleBlock::query()->whereIn('ai_rule_id', $draft->rules()->select('id'))->where('wording', 'keep every reply under 80 words')->exists())->toBeTrue();
});

test('a save is refused when someone else saved the draft first, naming them', function () {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $aina = User::factory()->admin()->withTwoFactor()->create(['name' => 'Aina']);
    $this->travelTo(now()->setTime(2, 42));
    $this->actingAs($aina)->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)]);
    $draft = $template->versions()->draft()->sole();
    $updatedAt = $draft->updated_at;
    $rules = aiCanvasRules($live);
    $rules[0]['blocks'][0]['wording'] = 'Late edit.';

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => $rules])
        ->assertSessionHasErrors(['draft' => 'Aina saved this draft at 14 Oct 10:42. Reload to see the changes. Your unsaved changes will be lost.']);

    expect($draft->refresh()->updated_at->eq($updatedAt))->toBeTrue()
        ->and(AiRuleBlock::query()->where('wording', 'Late edit.')->exists())->toBeFalse();
});

test('a refused save names who restored or published since', function (string $change) {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $aina = User::factory()->admin()->withTwoFactor()->create(['name' => 'Aina']);
    $badrul = User::factory()->admin()->withTwoFactor()->create(['name' => 'Badrul']);
    $this->actingAs($aina)->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)]);
    $updatedAt = $template->versions()->draft()->sole()->updated_at->toIso8601String();
    $this->travel(1)->minutes();

    $this->actingAs($badrul)->post(
        $change === 'restore' ? route('admin.ai-templates.versions.restore', [$template, $live]) : route('admin.ai-templates.publish', $template),
        ['draft_updated_at' => $updatedAt],
    )->assertSessionHasNoErrors();

    $this->actingAs($aina)
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => $updatedAt, 'rules' => aiCanvasRules($live)])
        ->assertSessionHasErrors('draft');

    expect(session('errors')->first('draft'))->toStartWith('Badrul saved this draft at');
})->with(['restore', 'publish']);

test('a rule with a broken shape is refused and nothing is saved', function (Closure $break, string $message) {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $rules = aiCanvasRules($live);
    $rules[1] = $break($rules[1], $rules[0]);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => $rules])
        ->assertSessionHasErrors(['rules.1' => $message]);

    expect($template->versions()->draft()->exists())->toBeFalse();
})->with([
    'two first blocks' => [fn (array $rule): array => [...$rule, 'arrows' => [...$rule['arrows'], ['from' => null, 'exit' => 'start', 'to' => $rule['blocks'][1]['ref']]]], 'This rule has two first blocks. Keep one arrow from its trigger.'],
    'a first arrow to another rule' => [fn (array $rule, array $other): array => [...$rule, 'arrows' => [['from' => null, 'exit' => 'start', 'to' => $other['blocks'][0]['ref']], $rule['arrows'][1]]], 'The rule\'s first arrow must point to a block of the same rule.'],
    'an arrow to another rule' => [fn (array $rule, array $other): array => [...$rule, 'arrows' => [...$rule['arrows'], ['from' => $rule['blocks'][1]['ref'], 'exit' => 'next', 'to' => $other['blocks'][0]['ref']]]], 'An arrow points to a block of another rule. Arrows stay inside one rule.'],
    'an exit the block lacks' => [fn (array $rule): array => [...$rule, 'arrows' => [...$rule['arrows'], ['from' => $rule['blocks'][0]['ref'], 'exit' => 'next', 'to' => $rule['blocks'][1]['ref']]]], '"30 days" has no next exit.'],
    'an exit the picked tool lacks' => [fn (array $rule): array => [
        ...$rule,
        'blocks' => [[...$rule['blocks'][0], 'kind' => 'tool', 'tool' => 'CheckRoomsAndPrices'], $rule['blocks'][1]],
        'arrows' => [$rule['arrows'][0], ['from' => $rule['blocks'][0]['ref'], 'exit' => 'next', 'to' => $rule['blocks'][1]['ref']]],
    ], '"30 days" has no next exit.'],
    'two arrows in' => [fn (array $rule): array => [...$rule, 'arrows' => [...$rule['arrows'], ['from' => $rule['blocks'][0]['ref'], 'exit' => 'else', 'to' => $rule['blocks'][1]['ref']]]], '"Hand over" takes one arrow in. Add a Merge in front of it.'],
]);

test('saving the draft needs two factor and the admin role', function () {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    config(['estatell.support_require_two_factor' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Two-factor required for this action.']);

    $this->actingAs(User::factory()->owner()->create())
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)])
        ->assertNotFound();

    expect($template->versions()->draft()->exists())->toBeFalse();
});

test('the line preview builds the rule on screen and saves nothing', function () {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $rule = aiCanvasRules($live)[1];
    $rule['blocks'][1]['wording'] = 'share the events page';
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson(route('admin.ai-templates.line-preview', $template), ['rule' => $rule])
        ->assertOk()
        ->assertExactJson(['line' => 'When the guest asks about weddings: if the date is within 30 days, share the events page.']);

    $rule['arrows'] = [];

    $this->actingAs($admin)
        ->postJson(route('admin.ai-templates.line-preview', $template), ['rule' => $rule])
        ->assertExactJson(['line' => null]);

    expect($template->versions()->draft()->exists())->toBeFalse();
});

test('a save takes new blocks and rules from the canvas and drops a deleted rule', function () {
    ['template' => $template, 'live' => $live, 'always' => $always] = aiTemplateWithLiveRules();
    $rules = aiCanvasRules($live);
    $wedding = $rules[1];
    $wedding['blocks'][] = ['ref' => '-1', 'kind' => 'merge', 'name' => 'Merge', 'wording' => null, 'tool' => null, 'x' => 960, 'y' => 180];
    $wedding['blocks'][] = ['ref' => '-2', 'kind' => 'step', 'name' => 'Share page', 'wording' => 'share the events page', 'tool' => null, 'x' => 640, 'y' => 240];
    $wedding['blocks'][] = ['ref' => '-4', 'kind' => 'step', 'name' => 'Thank', 'wording' => 'thank them', 'tool' => null, 'x' => 1280, 'y' => 180];
    $handOver = $wedding['blocks'][1]['ref'];
    $wedding['arrows'] = [
        $wedding['arrows'][0],
        $wedding['arrows'][1],
        ['from' => $wedding['blocks'][0]['ref'], 'exit' => 'else', 'to' => '-2'],
        ['from' => $handOver, 'exit' => 'next', 'to' => '-1'],
        ['from' => '-2', 'exit' => 'next', 'to' => '-1'],
        ['from' => '-1', 'exit' => 'next', 'to' => '-4'],
    ];
    $newKey = (string) Str::uuid();
    $newRule = [
        'key' => $newKey,
        'trigger' => 'always',
        'question' => null,
        'is_locked' => false,
        'blocks' => [['ref' => '-3', 'kind' => 'step', 'name' => 'Greeting', 'wording' => 'greet the guest by name', 'tool' => null, 'x' => 0, 'y' => 360]],
        'arrows' => [['from' => null, 'exit' => 'start', 'to' => '-3']],
    ];

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => [$wedding, $newRule]])
        ->assertSessionHasNoErrors();

    $draft = $template->versions()->draft()->with('rules.blocks', 'rules.connections')->sole();

    expect($draft->rules->pluck('key')->all())->toBe([$wedding['key'], $newKey])
        ->and($draft->rules->pluck('key'))->not->toContain($always->key)
        ->and($draft->rules[0]->blocks)->toHaveCount(5)
        ->and($draft->rules[0]->connections)->toHaveCount(6)
        ->and(app(AiRuleLineBuilder::class)->line($draft->rules[0]))
        ->toBe('When the guest asks about weddings: if the date is within 30 days, hand over; otherwise, share the events page; then thank them.')
        ->and(app(AiRuleLineBuilder::class)->line($draft->rules[1]))->toBe('Greet the guest by name.');
});

test('a question is refused on an Always rule', function () {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $rules = aiCanvasRules($live);
    $rules[0]['question'] = 'asks about parking';

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => $rules])
        ->assertSessionHasErrors('rules.0.question');

    expect($template->versions()->draft()->exists())->toBeFalse();
});

test('a tool block saves without a tool yet, and only with a guest tool', function () {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $rules = aiCanvasRules($live);
    $rules[1]['blocks'][0] = [...$rules[1]['blocks'][0], 'kind' => 'tool', 'wording' => null, 'tool' => null];
    $rules[1]['arrows'][1]['exit'] = 'found';
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $rules[1]['blocks'][0]['tool'] = 'DailyNumbers';

    $this->actingAs($admin)
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => $rules])
        ->assertSessionHasErrors('rules.1.blocks.0.tool');

    $rules[1]['blocks'][0]['tool'] = null;

    $this->actingAs($admin)
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => $rules])
        ->assertSessionHasNoErrors();

    $draftTool = AiRuleBlock::query()->where('kind', AiRuleBlockKind::Tool)->whereRelation('rule.version', 'ai_template_id', $template->id)->sole();

    expect($draftTool->tool)->toBeNull()
        ->and($draftTool->rule->version->number)->toBeNull();
});

test('a need block saves its own details from the canvas, without empty rows, and the preview reads them', function () {
    ['template' => $template, 'live' => $live] = aiTemplateWithLiveRules();
    $rules = aiCanvasRules($live);
    $wedding = $rules[1];
    $wedding['blocks'][] = ['ref' => '-1', 'kind' => 'need', 'name' => 'Ask first', 'wording' => null, 'tool' => null, 'needs' => ['the wedding date', '  ', null, 'the number of guests'], 'x' => 0, 'y' => 0];
    $wedding['blocks'][] = ['ref' => '-2', 'kind' => 'tool', 'name' => 'Check rooms', 'wording' => null, 'tool' => 'CheckRoomsAndPrices', 'needs' => null, 'x' => 320, 'y' => 0];
    $wedding['arrows'] = [
        ['from' => null, 'exit' => 'start', 'to' => '-1'],
        ['from' => '-1', 'exit' => 'next', 'to' => '-2'],
        ['from' => '-2', 'exit' => 'found', 'to' => $wedding['blocks'][0]['ref']],
        $wedding['arrows'][1],
    ];
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $line = 'When the guest asks about weddings: first make sure you know the arrival date, the departure date, the number of adults, the wedding date and the number of guests, and ask for the missing ones; then call CheckRoomsAndPrices; when it finds something, if the date is within 30 days, hand over.';

    $this->actingAs($admin)
        ->postJson(route('admin.ai-templates.line-preview', $template), ['rule' => $wedding])
        ->assertExactJson(['line' => $line]);

    $this->actingAs($admin)
        ->put(route('admin.ai-templates.draft.update', $template), ['draft_updated_at' => null, 'rules' => [$rules[0], $wedding]])
        ->assertSessionHasNoErrors();

    $need = AiRuleBlock::query()->where('kind', AiRuleBlockKind::Need)->whereRelation('rule.version', 'ai_template_id', $template->id)->with('needs', 'rule.blocks.needs', 'rule.connections')->sole();

    expect($need->needs->map->only(['position', 'wording'])->all())->toBe([
        ['position' => 1, 'wording' => 'the wedding date'],
        ['position' => 2, 'wording' => 'the number of guests'],
    ])
        ->and(app(AiRuleLineBuilder::class)->line($need->rule))->toBe($line);
});
