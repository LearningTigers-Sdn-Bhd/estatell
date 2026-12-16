<?php

use App\Enums\AiRuleBlockKind;
use App\Features\AiAssistant;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * Give a rule the key of another, as a copy or a later version of it has.
 */
function withAiRuleKeyOf(AiRule $rule, AiRule $source): AiRule
{
    $rule->update(['key' => $source->key]);

    return $rule;
}

test('the AI rules tab shows each rule in prompt order with its source', function () {
    $property = Property::factory()->create(['name' => 'Sand Bay']);
    Feature::for($property)->activate(AiAssistant::class);

    $template = AiTemplate::factory()->create(['name' => 'Resort']);
    $v1 = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $refund = addAlwaysAiRule($v1, 'never promise a refund', 1, locked: true);
    $short = addAlwaysAiRule($v1, 'keep replies short', 2);
    $wifi = addAlwaysAiRule($v1, 'never share the Wi-Fi password', 3, locked: true);

    // v2 unlocks the Wi-Fi rule. The property has no copy of it yet, so it stays From template.
    $v2 = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    withAiRuleKeyOf(addAlwaysAiRule($v2, 'never promise a refund', 1, locked: true), $refund);
    withAiRuleKeyOf(addAlwaysAiRule($v2, 'keep replies short', 2), $short);
    withAiRuleKeyOf(addAlwaysAiRule($v2, 'never share the Wi-Fi password', 3), $wifi);

    $propertyVersion = AiRuleVersion::factory()->forProperty($property, $v1)->published()->create();
    withAiRuleKeyOf(addAlwaysAiRule($propertyVersion, 'keep replies short and kind', 2), $short);
    $wedding = AiRule::factory()->for($propertyVersion, 'version')->forQuestion('asks about weddings')->create(['position' => 1]);
    startAiRuleAt(addAiRuleBlock($wedding, AiRuleBlockKind::Step, 'hand over'));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/properties/show')
            ->where('tab', 'ai-rules')
            ->where('aiRulesOn', true)
            ->where('aiRules.liveNumber', 1)
            ->where('aiRules.templateName', 'Resort')
            ->where('aiRules.templateNumber', 1)
            ->has('aiRules.rules', 4)
            ->where('aiRules.rules.0.line', 'Never promise a refund.')
            ->where('aiRules.rules.0.source.value', 'from_template')
            ->where('aiRules.rules.1.line', 'Keep replies short and kind.')
            ->where('aiRules.rules.1.source.value', 'property_copy')
            ->where('aiRules.rules.2.line', 'Never share the Wi-Fi password.')
            ->where('aiRules.rules.2.source.value', 'from_template')
            ->where('aiRules.rules.3.question', 'asks about weddings')
            ->where('aiRules.rules.3.source.value', 'property_only')
            ->where('aiRules.rules.3.sourceDescription', 'Added for this property. No template has it.'));
});

test('a property with no rules of its own shows the Default fallback', function () {
    $property = Property::factory()->create();
    Feature::for($property)->activate(AiAssistant::class);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('aiRules.liveNumber', null)
            ->where('aiRules.templateName', null)
            ->has('aiRules.rules', 0));
});

test('the AI rules tab is hidden and not found while the AI assistant is off', function () {
    $property = Property::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.properties.show', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('aiRulesOn', false));
    $this->actingAs($admin)->get(route('admin.properties.ai-rules', $property->code))->assertNotFound();
});

test('property staff cannot open the AI rules tab', function () {
    $owner = User::factory()->owner()->create();
    Feature::for($owner->property)->activate(AiAssistant::class);

    $this->actingAs($owner)->get(route('admin.properties.ai-rules', $owner->property->code))->assertNotFound();
});
