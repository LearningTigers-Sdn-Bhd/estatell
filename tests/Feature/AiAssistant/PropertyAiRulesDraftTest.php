<?php

use App\Features\AiAssistant;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AiRuleSetup.php';

test('the first save makes a draft on the same template version, keeps each rule in place and puts a new rule last', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $added = newAlwaysAiCanvasRule('greet the guest by name');

    $this->actingAs($admin = aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.draft.update', $property->code), [
            'draft_updated_at' => null,
            'rules' => [...aiCanvasRules($live), $added],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()->with('rules')->sole();

    expect($draft->based_on_version_id)->toBe($live->based_on_version_id)
        ->and($draft->rules->sortBy('position')->pluck('position', 'key')->values()->all())->toBe([2, 3, 4])
        ->and($draft->rules->firstWhere('key', $added['key'])->is_locked)->toBeFalse()
        ->and($live->rules()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'ai-rules.draft-saved')->sole()->causer_id)->toBe($admin->id);
});

test('a From template rule cannot be saved on a property', function () {
    ['property' => $property, 'live' => $live, 'locked' => $locked] = propertyOnResortAiRules();
    $templateRule = aiCanvasRules($locked->version)[0];

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.draft.update', $property->code), [
            'draft_updated_at' => null,
            'rules' => [...aiCanvasRules($live), $templateRule],
        ])
        ->assertSessionHasErrors(['rules' => 'From template rules can only be changed on the template.']);

    expect(AiRuleVersion::query()->where('property_id', $property->id)->draft()->exists())->toBeFalse();
});

test('a save on a changed draft is refused and names who saved first', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $aina = User::factory()->admin()->withTwoFactor()->create(['name' => 'Aina']);

    $this->actingAs($aina)->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)]);

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => null, 'rules' => []])
        ->assertSessionHasErrors('draft');

    expect(session('errors')->first('draft'))->toStartWith('Aina saved this draft at')
        ->and(AiRuleVersion::query()->where('property_id', $property->id)->draft()->sole()->rules()->count())->toBe(2);
});

test('a refused save names who published the draft since', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $aina = User::factory()->admin()->withTwoFactor()->create(['name' => 'Aina']);
    $badrul = User::factory()->admin()->withTwoFactor()->create(['name' => 'Badrul']);
    $this->actingAs($aina)->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)]);
    $updatedAt = AiRuleVersion::query()->where('property_id', $property->id)->draft()->sole()->updated_at->toIso8601String();
    $this->actingAs($badrul)->post(route('admin.properties.ai-rules.publish', $property->code), ['draft_updated_at' => $updatedAt])->assertSessionHasNoErrors();

    $this->actingAs($aina)
        ->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => $updatedAt, 'rules' => aiCanvasRules($live)])
        ->assertSessionHasErrors('draft');

    expect(session('errors')->first('draft'))->toStartWith('Badrul saved this draft at');
});

test('the tab shows the draft, with the templates it can be put on', function () {
    ['property' => $property, 'live' => $live, 'template' => $resort] = propertyOnResortAiRules();
    $admin = aiRulesAdmin();
    $this->actingAs($admin)->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => null, 'rules' => [aiCanvasRules($live)[0]]]);
    $city = AiTemplate::factory()->create(['name' => 'City hotel']);
    addAlwaysAiRule(AiRuleVersion::factory()->forTemplate($city)->published()->create(), 'be brief', 1);
    AiTemplate::factory()->draft()->create(['name' => 'Unfinished']);

    $this->actingAs($admin)
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('aiRules.liveNumber', 1)
            ->where('aiRules.showsDraft', true)
            ->whereType('aiRules.draftUpdatedAt', 'string')
            ->where('aiRules.templateId', $resort->id)
            ->has('aiRules.rules', 2)
            ->where('aiRules.rules.0.source.value', 'from_template')
            ->where('aiRules.rules.1.source.value', 'property_copy')
            ->where('aiRules.templateOptions', fn ($options) => collect($options)->pluck('label')->contains('City hotel')
                && collect($options)->pluck('label')->contains('Resort')
                && ! collect($options)->pluck('label')->contains('Unfinished')));
});

test('picking a template replaces the Property copy rules and keeps the Property only rules', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $city = AiTemplate::factory()->create(['name' => 'City hotel']);
    $cityVersion = AiRuleVersion::factory()->forTemplate($city)->published()->create();
    addAlwaysAiRule($cityVersion, 'mention the train station', 1);
    addAlwaysAiRule($cityVersion, 'never share door codes', 2, locked: true);

    $this->actingAs($admin = aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.template.update', $property->code), ['ai_template_id' => $city->id, 'draft_updated_at' => null])
        ->assertSessionHasNoErrors();

    $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()->with('rules.blocks')->sole();

    expect($draft->based_on_version_id)->toBe($cityVersion->id)
        ->and($draft->rules->pluck('question')->filter()->values()->all())->toBe(['asks about weddings'])
        ->and($draft->rules->flatMap->blocks->pluck('wording')->sort()->values()->all())->toBe(['hand over', 'mention the train station'])
        ->and($draft->rules->every(fn (AiRule $rule): bool => ! $rule->is_locked))->toBeTrue()
        ->and($live->rules()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'ai-rules.template-picked')->sole()->causer_id)->toBe($admin->id);
});

test('picking a template replaces a kept rule whose key is in the new template', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $key = (string) $live->rules()->where('question', 'asks about weddings')->value('key');
    $city = AiTemplate::factory()->create(['name' => 'City hotel']);
    $cityVersion = AiRuleVersion::factory()->forTemplate($city)->published()->create();
    addAlwaysAiRule($cityVersion, 'share the events page', 1)->update(['key' => $key]);

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.template.update', $property->code), ['ai_template_id' => $city->id, 'draft_updated_at' => null])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()->with('rules.blocks')->sole();

    expect($draft->rules->pluck('key')->all())->toBe([$key])
        ->and($draft->rules->flatMap->blocks->pluck('wording')->all())->toBe(['share the events page']);
});

test('a property with no rules starts a draft by picking a template', function () {
    $property = Property::factory()->create();
    Feature::for($property)->activate(AiAssistant::class);
    $city = AiTemplate::factory()->create();
    $cityVersion = AiRuleVersion::factory()->forTemplate($city)->published()->create();
    addAlwaysAiRule($cityVersion, 'mention the train station', 1);

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.template.update', $property->code), ['ai_template_id' => $city->id, 'draft_updated_at' => null]);

    $draft = AiRuleVersion::query()->where('property_id', $property->id)->sole();

    expect($draft->number)->toBeNull()
        ->and($draft->based_on_version_id)->toBe($cityVersion->id)
        ->and($draft->rules()->count())->toBe(1);
});

test('a template that is not Available or has no live version cannot be picked', function (Closure $makeTemplate) {
    ['property' => $property] = propertyOnResortAiRules();

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.template.update', $property->code), ['ai_template_id' => $makeTemplate()->id, 'draft_updated_at' => null])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'The template was not changed. Reload and try again.']);

    expect(AiRuleVersion::query()->where('property_id', $property->id)->draft()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'ai-rules.template-picked')->exists())->toBeFalse();
})->with([
    'draft' => fn (): AiTemplate => tap(AiTemplate::factory()->draft()->create(), fn (AiTemplate $template) => AiRuleVersion::factory()->forTemplate($template)->published()->create()),
    'retired' => fn (): AiTemplate => tap(AiTemplate::factory()->retired()->create(), fn (AiTemplate $template) => AiRuleVersion::factory()->forTemplate($template)->published()->create()),
    'no live version' => fn (): AiTemplate => AiTemplate::factory()->create(),
]);

test('the line preview of a property rule reads the canvas', function () {
    ['property' => $property] = propertyOnResortAiRules();

    $this->actingAs(aiRulesAdmin())
        ->postJson(route('admin.properties.ai-rules.line-preview', $property->code), ['rule' => newAlwaysAiCanvasRule('greet the guest by name')])
        ->assertOk()
        ->assertJson(['line' => 'Greet the guest by name.']);
});

test('the AI rules writes need the AI assistant on and an admin', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)])
        ->assertNotFound();

    Feature::for($property)->deactivate(AiAssistant::class);

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => null, 'rules' => aiCanvasRules($live)])
        ->assertNotFound();

    expect(AiRuleVersion::query()->where('property_id', $property->id)->draft()->exists())->toBeFalse();
});
