<?php

use App\Features\AiAssistant;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * A fixed UUID for a rule's name, so one rule keeps its key across versions.
 */
function aiRuleKeyFor(string $name): string
{
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(md5($name), 4));
}

/**
 * Turns rule keys back into the names `aiRuleKeyFor` was given.
 *
 * @param  array<string, mixed>  $byKey
 * @return array<string, mixed>
 */
function aiRuleNames(array $byKey): array
{
    $names = collect(['refund', 'replies', 'breakfast', 'parking', 'wifi', 'wedding', 'late', 'codes'])
        ->mapWithKeys(fn (string $name): array => [aiRuleKeyFor($name) => $name]);

    return collect($byKey)->mapWithKeys(fn (mixed $value, string $key): array => [$names[$key] ?? $key => $value])->all();
}

/**
 * An Always rule with one Step, under the key of a name.
 */
function keyedAlwaysAiRule(AiRuleVersion $version, string $name, string $wording, int $position, bool $locked = false): AiRule
{
    $rule = addAlwaysAiRule($version, $wording, $position, $locked);
    $rule->update(['key' => aiRuleKeyFor($name)]);

    return $rule;
}

/**
 * Sand Bay on Resort v1, with Resort v2 live. v2 holds one rule of each kind Compare shows: refund now unlocked,
 * replies changed in both, breakfast changed only in the template, parking removed, wifi now locked, late check-out
 * new; plus a new locked rule, which Compare leaves out. Sand Bay also has a wedding rule of its own.
 *
 * @return array{property: Property, live: AiRuleVersion, v2: AiRuleVersion}
 */
function propertyWithAiTemplateUpdate(): array
{
    $property = Property::factory()->create(['name' => 'Sand Bay']);
    Feature::for($property)->activate(AiAssistant::class);
    $template = AiTemplate::factory()->create(['name' => 'Resort']);

    $v1 = AiRuleVersion::factory()->forTemplate($template)->published(1)->create();
    keyedAlwaysAiRule($v1, 'refund', 'never promise a refund', 1, locked: true);
    keyedAlwaysAiRule($v1, 'replies', 'keep replies short', 2);
    keyedAlwaysAiRule($v1, 'breakfast', 'mention breakfast', 3);
    keyedAlwaysAiRule($v1, 'parking', 'offer parking', 4);
    keyedAlwaysAiRule($v1, 'wifi', 'share the wifi name', 5);

    $live = AiRuleVersion::factory()->forProperty($property, $v1)->published()->create();
    keyedAlwaysAiRule($live, 'replies', 'keep replies short and kind', 2);
    keyedAlwaysAiRule($live, 'breakfast', 'mention breakfast', 3);
    keyedAlwaysAiRule($live, 'parking', 'offer parking', 4);
    keyedAlwaysAiRule($live, 'wifi', 'share the wifi name', 5);
    keyedAlwaysAiRule($live, 'wedding', 'hand weddings over', 6);

    $v2 = AiRuleVersion::factory()->forTemplate($template)->published(2)->create();
    keyedAlwaysAiRule($v2, 'refund', 'never promise a refund', 1);
    keyedAlwaysAiRule($v2, 'replies', 'keep replies very short', 2);
    keyedAlwaysAiRule($v2, 'breakfast', 'mention breakfast from 7 am', 3);
    keyedAlwaysAiRule($v2, 'wifi', 'share the wifi name', 5, locked: true);
    keyedAlwaysAiRule($v2, 'late', 'offer a late check-out', 7);
    keyedAlwaysAiRule($v2, 'codes', 'never share door codes', 8, locked: true);

    return ['property' => $property, 'live' => $live, 'v2' => $v2];
}

/**
 * The draft's rules as `name => wording of its block`, by name.
 *
 * @return array<string, string>
 */
function aiDraftWordings(Property $property): array
{
    $wordings = aiRuleNames(AiRuleVersion::query()->where('property_id', $property->id)->draft()->sole()
        ->rules()->with('blocks')->get()
        ->mapWithKeys(fn (AiRule $rule): array => [$rule->key => (string) $rule->blocks->first()?->wording])
        ->all());
    ksort($wordings);

    return $wordings;
}

test('the tab shows the update with a row for each kind and its default tick', function () {
    ['property' => $property] = propertyWithAiTemplateUpdate();

    $this->actingAs(aiRulesAdmin())
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('aiRules.update.templateName', 'Resort')
            ->where('aiRules.update.fromNumber', 1)
            ->where('aiRules.update.toNumber', 2)
            ->where('aiRules.update.rows', fn ($rows) => collect($rows)->map(fn (array $row): array => [array_key_first(aiRuleNames([$row['key'] => true])), $row['kind']['value'], $row['isChoice'], $row['ticked']])->all() === [
                ['refund', 'now_unlocked', false, true],
                ['replies', 'changed_here_too', true, false],
                ['breakfast', 'changed', true, true],
                ['wifi', 'now_locked', false, true],
                ['late', 'new', true, true],
                ['parking', 'removed', true, true],
            ]));
});

test('apply takes the ticked rules into the draft and moves it to the new template version', function () {
    ['property' => $property, 'v2' => $v2] = propertyWithAiTemplateUpdate();

    $this->actingAs($admin = aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.update', $property->code), ['draft_updated_at' => null, 'keys' => array_map(aiRuleKeyFor(...), ['breakfast', 'late', 'parking'])])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'The update is in the draft. Guests still get the live rules until you publish.']);

    $draft = AiRuleVersion::query()->where('property_id', $property->id)->draft()->sole();

    expect($draft->based_on_version_id)->toBe($v2->id)
        ->and(aiDraftWordings($property))->toBe([
            'breakfast' => 'mention breakfast from 7 am',
            'late' => 'offer a late check-out',
            'refund' => 'never promise a refund',
            'replies' => 'keep replies short and kind',
            'wedding' => 'hand weddings over',
        ])
        ->and($draft->rules()->where('key', aiRuleKeyFor('breakfast'))->value('position'))->toBe(3)
        ->and(Activity::query()->where('event', 'ai-rules.update-applied')->sole()->causer_id)->toBe($admin->id);

    $this->actingAs($admin)
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('aiRules.update', null));
});

test('an unticked change keeps the property\'s rule, and an unticked removal keeps it as Property only', function () {
    ['property' => $property] = propertyWithAiTemplateUpdate();

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.update', $property->code), ['draft_updated_at' => null, 'keys' => [aiRuleKeyFor('replies')]]);

    $this->actingAs(aiRulesAdmin())
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('aiRules.rules', fn ($rules) => aiRuleNames(collect($rules)->mapWithKeys(fn (array $rule): array => [$rule['key'] => $rule['source']['value']])->all()) === [
                'refund' => 'property_copy',
                'replies' => 'property_copy',
                'breakfast' => 'property_copy',
                'parking' => 'property_only',
                'wifi' => 'from_template',
                'wedding' => 'property_only',
                'codes' => 'from_template',
            ]));

    expect(aiDraftWordings($property))->toBe([
        'breakfast' => 'mention breakfast',
        'parking' => 'offer parking',
        'refund' => 'never promise a refund',
        'replies' => 'keep replies very short',
        'wedding' => 'hand weddings over',
    ]);
});

test('apply is refused for a stale draft or when the property is on the live template version', function () {
    ['property' => $property, 'live' => $live] = propertyWithAiTemplateUpdate();
    $wedding = collect(aiCanvasRules($live))->firstWhere('key', aiRuleKeyFor('wedding'));
    $this->actingAs(aiRulesAdmin())->put(route('admin.properties.ai-rules.draft.update', $property->code), ['draft_updated_at' => null, 'rules' => [$wedding]])->assertSessionHasNoErrors();

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.update', $property->code), ['draft_updated_at' => null, 'keys' => []])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'The update was not applied. Reload and try again.']);

    ['property' => $upToDate] = propertyOnResortAiRules();

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.update', $upToDate->code), ['draft_updated_at' => null, 'keys' => []])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'The update was not applied. Reload and try again.']);

    expect(AiRuleVersion::query()->where('property_id', $upToDate->id)->draft()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'ai-rules.update-applied')->exists())->toBeFalse();
});

test('apply needs the AI assistant on', function () {
    ['property' => $property] = propertyWithAiTemplateUpdate();
    Feature::for($property)->deactivate(AiAssistant::class);

    $this->actingAs(aiRulesAdmin())
        ->put(route('admin.properties.ai-rules.update', $property->code), ['draft_updated_at' => null, 'keys' => []])
        ->assertNotFound();
});
