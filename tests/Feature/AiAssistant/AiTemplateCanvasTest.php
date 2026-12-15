<?php

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/AiRuleSetup.php';

test('the Flow tab shows the live version with each rule line when there is no draft', function () {
    $template = AiTemplate::factory()->create(['name' => 'Resort']);
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($live, 'keep replies short', 1, locked: true);
    $rule = AiRule::factory()->for($live, 'version')->forQuestion('asks about weddings')->create(['position' => 1]);
    $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the date is within 30 days', '30 days'));
    addAiRuleArrow($if, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'hand over'), 'yes');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.show', $template))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ai-templates/show')
            ->where('template.name', 'Resort')
            ->where('template.liveNumber', 1)
            ->where('template.showsDraft', false)
            ->has('template.rules', 2)
            ->where('template.rules.0.trigger', 'always')
            ->where('template.rules.0.isLocked', true)
            ->where('template.rules.0.line', 'Keep replies short.')
            ->where('template.rules.1.trigger', 'when')
            ->where('template.rules.1.question', 'asks about weddings')
            ->where('template.rules.1.blocks.0.name', '30 days')
            ->where('template.rules.1.blocks.0.kindLabel', 'If')
            ->has('template.rules.1.arrows', 2)
            ->where('template.rules.1.arrows.0.fromBlockId', null)
            ->where('template.rules.1.arrows.0.exit', 'start')
            ->where('template.rules.1.arrows.1.exit', 'yes')
            ->where('template.rules.1.line', 'When the guest asks about weddings: if the date is within 30 days, hand over.'));
});

test('the Flow tab shows the draft when there is one, and a broken rule has no line', function () {
    $template = AiTemplate::factory()->create();
    addAlwaysAiRule(AiRuleVersion::factory()->forTemplate($template)->published()->create(), 'Live rule.', 1);
    $draft = AiRuleVersion::factory()->forTemplate($template)->draft()->create();
    addAiRuleBlock(AiRule::factory()->for($draft, 'version')->forQuestion('asks about weddings')->create(['position' => 1]), AiRuleBlockKind::Step, 'hand over');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.show', $template))
        ->assertInertia(fn (Assert $page) => $page
            ->where('template.liveNumber', 1)
            ->where('template.showsDraft', true)
            ->has('template.rules', 1)
            ->where('template.rules.0.question', 'asks about weddings')
            ->where('template.rules.0.line', null));
});

test('the Flow tab sends the guest tools and each block\'s exits, a tool block\'s from its tool', function () {
    $template = AiTemplate::factory()->create();
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $rule = AiRule::factory()->for($live, 'version')->forQuestion('asks for a person')->create(['position' => 1]);
    startAiRuleAt(addAiToolBlock($rule, AiTool::HandOver));
    $check = AiRule::factory()->for($live, 'version')->forQuestion('asks for a room')->create(['position' => 2]);
    startAiRuleAt(addAiToolBlock($check, AiTool::CheckRoomsAndPrices));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.show', $template))
        ->assertInertia(fn (Assert $page) => $page
            ->where('template.rules.0.blocks.0.exits', ['next'])
            ->where('template.rules.1.blocks.0.exits', ['found', 'none'])
            ->where('template.tools', fn ($tools): bool => collect($tools)->pluck('value')->all() === ['PropertyFacts', 'CheckRoomsAndPrices', 'SendQuoteLink', 'ReadMyStay', 'MakeGuestRequest', 'HandOver'])
            ->where('template.tools.1.label', 'Check rooms and prices')
            ->where('template.tools.1.exits', ['found', 'none'])
            ->where('template.tools.3.places', ['Concierge stay'])
            ->where('template.tools.1.guestNeeds', ['the arrival date', 'the departure date', 'the number of adults'])
            ->where('template.tools.5.guestNeeds', []));
});

test('the Flow tab sends a need block\'s own details in order', function () {
    $template = AiTemplate::factory()->create();
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $rule = AiRule::factory()->for($live, 'version')->forQuestion('asks to be called back')->create(['position' => 1]);
    startAiRuleAt(addAiNeedBlock($rule, ['the guest\'s name', 'the guest\'s phone number']));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.show', $template))
        ->assertInertia(fn (Assert $page) => $page
            ->where('template.rules.0.blocks.0.needs', ['the guest\'s name', 'the guest\'s phone number'])
            ->where('template.rules.0.line', 'When the guest asks to be called back: first make sure you know the guest\'s name and the guest\'s phone number, and ask for the missing ones.'));
});

test('property staff cannot open the Flow tab', function () {
    $this->actingAs(User::factory()->owner()->create())
        ->get(route('admin.ai-templates.show', AiTemplate::factory()->create()))
        ->assertNotFound();
});
