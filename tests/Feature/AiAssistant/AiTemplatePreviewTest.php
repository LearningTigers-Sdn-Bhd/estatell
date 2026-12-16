<?php

use App\Enums\AiPlace;
use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use App\Services\AiAssistant\AssistantInstructions;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/AiRuleSetup.php';

test('the preview shows the live rules between the parts from code, per place', function () {
    $template = AiTemplate::factory()->create(['name' => 'Resort']);
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($live, 'Mention the sunset deck', 2);
    addAlwaysAiRule($live, 'keep replies short', 1);
    $instructions = app(AssistantInstructions::class);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.preview', $template))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ai-templates/preview')
            ->where('template.name', 'Resort')
            ->where('template.liveNumber', 1)
            ->where('template.showsDraft', false)
            ->where('template.ruleCount', 2)
            ->where('template.leftOutRules', [])
            ->has('template.places', 3)
            ->where('template.places.0.label', 'Concierge lobby')
            ->where('template.places.1.label', 'Concierge stay')
            ->where('template.places.2.label', 'Chat API')
            ->where('template.places.0.parts.0.text', "You are the assistant of {the property's name}, a place to stay. You help guests with questions about this property only.")
            ->where('template.places.0.parts.0.fromCode', true)
            ->where('template.places.0.parts.1.text', "# Rules\n\n- Keep replies short.\n- Mention the sunset deck.")
            ->where('template.places.0.parts.1.fromCode', false)
            ->where('template.places.0.parts.2.text', $instructions->place(AiPlace::ConciergeLobby))
            ->where('template.places.1.parts.2.text', $instructions->place(AiPlace::ConciergeStay))
            ->where('template.places.2.parts.2.text', $instructions->place(AiPlace::Api))
            ->where('template.places.0.parts', fn ($parts): bool => collect($parts)->map(fn (array $part): array => [$part['title'], $part['source']])->all() === [
                ['Opening', 'From code'],
                ['Rules', null],
                ['Where the chat is', 'From code'],
                ['Property facts', 'Filled in by each property'],
                ['Language', 'From code'],
                ['Handover message', 'Filled in by each property'],
                ['Today', 'Filled in by each property'],
            ]));
});

test('the preview shows the draft when there is one and leaves out a rule that cannot be built', function () {
    $template = AiTemplate::factory()->create();
    addAlwaysAiRule(AiRuleVersion::factory()->forTemplate($template)->published()->create(), 'Live rule.', 1);
    $draft = AiRuleVersion::factory()->forTemplate($template)->draft()->create();
    addAlwaysAiRule($draft, 'Draft rule.', 1);
    addAiRuleBlock(AiRule::factory()->for($draft, 'version')->forQuestion('asks about weddings')->create(['position' => 2]), AiRuleBlockKind::Step, 'hand over');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.preview', $template))
        ->assertInertia(fn (Assert $page) => $page
            ->where('template.showsDraft', true)
            ->where('template.ruleCount', 1)
            ->where('template.leftOutRules', ['When the guest asks about weddings'])
            ->where('template.places.0.parts.1.text', "# Rules\n\n- Draft rule."));
});

test('the preview leaves out a rule in a place that lacks its tool, with a note', function () {
    $template = AiTemplate::factory()->create();
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($live, 'Keep replies short.', 1);
    $bill = AiRule::factory()->for($live, 'version')->forQuestion('asks about their bill')->create(['position' => 2]);
    startAiRuleAt(addAiToolBlock($bill, AiTool::ReadMyStay));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.preview', $template))
        ->assertInertia(fn (Assert $page) => $page
            ->where('template.places.0.parts.1.text', "# Rules\n\n- Keep replies short.")
            ->where('template.places.0.missingToolRules', ['When the guest asks about their bill: Concierge lobby has no Read my stay.'])
            ->where('template.places.1.parts.1.text', "# Rules\n\n- Keep replies short.\n- When the guest asks about their bill: call ReadMyStay.")
            ->where('template.places.1.missingToolRules', [])
            ->where('template.places.2.missingToolRules', ['When the guest asks about their bill: Chat API has no Read my stay.']));
});

test('the preview lists each rule with its lock, its tools and why a place leaves it out', function () {
    $template = AiTemplate::factory()->create();
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($live, 'never promise a refund', 1, locked: true);
    $bill = AiRule::factory()->for($live, 'version')->forQuestion('asks about their bill')->create(['position' => 2]);
    startAiRuleAt(addAiToolBlock($bill, AiTool::ReadMyStay));
    $billRule = [
        'trigger' => 'when',
        'name' => 'asks about their bill',
        'isLocked' => false,
        'text' => 'call ReadMyStay.',
        'tools' => [['value' => 'ReadMyStay', 'label' => 'Read my stay']],
    ];

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.preview', $template))
        ->assertInertia(fn (Assert $page) => $page
            ->has('template.places.0.rules', 2)
            ->where('template.places.0.rules.0.trigger', 'always')
            ->where('template.places.0.rules.0.isLocked', true)
            ->where('template.places.0.rules.0.text', 'Never promise a refund.')
            ->where('template.places.0.rules.0.tools', [])
            ->where('template.places.0.rules.0.leftOut', null)
            ->where('template.places.0.rules.1', [...$billRule, 'leftOut' => 'Concierge lobby has no Read my stay.'])
            ->where('template.places.1.rules.1', [...$billRule, 'leftOut' => null]));
});

test('property staff cannot open the prompt preview', function () {
    $this->actingAs(User::factory()->owner()->create())
        ->get(route('admin.ai-templates.preview', AiTemplate::factory()->create()))
        ->assertNotFound();
});
