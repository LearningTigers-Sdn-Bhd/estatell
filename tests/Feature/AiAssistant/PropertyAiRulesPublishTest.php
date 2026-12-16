<?php

use App\Features\AiAssistant;
use App\Models\AiRule;
use App\Models\AiRuleLine;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Services\AiAssistant\AiRuleLineBuilder;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * Saves the property's live rules plus one more Always rule as its draft, through the tab.
 */
function savePropertyAiRulesDraft(Property $property, AiRuleVersion $live, string $wording = 'greet the guest by name'): AiRuleVersion
{
    test()->actingAs(aiRulesAdmin())->put(route('admin.properties.ai-rules.draft.update', $property->code), [
        'draft_updated_at' => null,
        'rules' => [...aiCanvasRules($live), newAlwaysAiCanvasRule($wording)],
    ]);

    return AiRuleVersion::query()->where('property_id', $property->id)->draft()->sole();
}

test('publish makes the draft the next live version and builds its lines at once', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $draft = savePropertyAiRulesDraft($property, $live);

    $this->actingAs($admin = aiRulesAdmin())
        ->post(route('admin.properties.ai-rules.publish', $property->code), ['draft_updated_at' => $draft->updated_at->toIso8601String()])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Sand Bay v2 is live.']);

    expect($draft->refresh()->number)->toBe(2)
        ->and($draft->published_by_user_id)->toBe($admin->id)
        ->and(AiRuleLine::query()->where('property_id', $property->id)->pluck('text')->implode(' '))->toContain('Greet the guest by name.')
        ->and(Activity::query()->where('event', 'ai-rules.published')->sole()->causer_id)->toBe($admin->id);
});

test('publish is refused for a stale draft or a rule that fails a check, and keeps the draft', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $draft = savePropertyAiRulesDraft($property, $live);

    $this->actingAs(aiRulesAdmin())
        ->post(route('admin.properties.ai-rules.publish', $property->code), ['draft_updated_at' => '2026-01-01T00:00:00+00:00'])
        ->assertSessionHasErrors('draft');

    $noStart = AiRule::factory()->for($draft, 'version')->forQuestion('asks about parking')->create(['position' => 9]);
    $draft->touch();

    $this->actingAs(aiRulesAdmin())
        ->post(route('admin.properties.ai-rules.publish', $property->code), ['draft_updated_at' => $draft->refresh()->updated_at->toIso8601String()])
        ->assertSessionHasErrors("rule_{$noStart->id}");

    expect($draft->refresh()->number)->toBeNull()
        ->and(Activity::query()->where('event', 'ai-rules.published')->exists())->toBeFalse();
});

test('a failed build keeps the old lines and shows Rules not updated until Try again works', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $this->actingAs(aiRulesAdmin())->post(route('admin.properties.ai-rules.rebuild', $property->code));
    $oldLines = AiRuleLine::query()->where('property_id', $property->id)->pluck('text')->all();
    $draft = savePropertyAiRulesDraft($property, $live);

    $this->partialMock(AiRuleLineBuilder::class)->shouldReceive('forProperty')->once()->andThrow(new LogicException('broken rule'));

    $this->actingAs(aiRulesAdmin())
        ->post(route('admin.properties.ai-rules.publish', $property->code), ['draft_updated_at' => $draft->updated_at->toIso8601String()])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'v2 is published, but the rules were not updated. Guests still get the old rules.']);

    expect($draft->refresh()->build_failed_at)->not->toBeNull()
        ->and(AiRuleLine::query()->where('property_id', $property->id)->pluck('text')->all())->toBe($oldLines);

    $this->actingAs(aiRulesAdmin())
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('aiRules.buildFailed', true));

    $this->app->forgetInstance(AiRuleLineBuilder::class);

    $this->actingAs(aiRulesAdmin())
        ->post(route('admin.properties.ai-rules.rebuild', $property->code))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rules updated. Guests get the live rules.']);

    expect($draft->refresh()->build_failed_at)->toBeNull()
        ->and(AiRuleLine::query()->where('property_id', $property->id)->pluck('text')->implode(' '))->toContain('Greet the guest by name.');
});

test('restore copies a published version and its template version into the draft', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    $draft = savePropertyAiRulesDraft($property, $live);
    $this->actingAs(aiRulesAdmin())->post(route('admin.properties.ai-rules.publish', $property->code), ['draft_updated_at' => $draft->updated_at->toIso8601String()]);
    $draft = savePropertyAiRulesDraft($property, $draft->refresh(), 'offer a late check-out');

    $this->actingAs($admin = aiRulesAdmin())
        ->get(route('admin.properties.ai-rules', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('aiRules.versions.0.number', 2)
            ->where('aiRules.versions.0.isLive', true)
            ->where('aiRules.versions.1.number', 1));

    $this->actingAs($admin)
        ->post(route('admin.properties.ai-rules.versions.restore', [$property->code, $live->id]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'v1 copied into the draft. Guests keep the live rules until you publish.']);

    $restored = AiRuleVersion::query()->where('property_id', $property->id)->draft()->with('rules')->sole();

    expect($restored->id)->toBe($draft->id)
        ->and($restored->based_on_version_id)->toBe($live->based_on_version_id)
        ->and($restored->rules->pluck('key')->sort()->values()->all())->toBe($live->rules()->pluck('key')->sort()->values()->all())
        ->and(Activity::query()->where('event', 'ai-rules.restored')->sole()->causer_id)->toBe($admin->id);
});

test('another property\'s version cannot be restored', function () {
    ['property' => $property] = propertyOnResortAiRules();
    $other = AiRuleVersion::factory()->forProperty()->published()->create();

    $this->actingAs(aiRulesAdmin())
        ->post(route('admin.properties.ai-rules.versions.restore', [$property->code, $other->id]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'That version cannot be restored. Reload the page and try again.']);

    expect(AiRuleVersion::query()->where('property_id', $property->id)->draft()->exists())->toBeFalse();
});

test('publish, Try again and restore need the AI assistant on', function () {
    ['property' => $property, 'live' => $live] = propertyOnResortAiRules();
    Feature::for($property)->deactivate(AiAssistant::class);

    $this->actingAs(aiRulesAdmin())->post(route('admin.properties.ai-rules.publish', $property->code), ['draft_updated_at' => 'x'])->assertNotFound();
    $this->actingAs(aiRulesAdmin())->post(route('admin.properties.ai-rules.rebuild', $property->code))->assertNotFound();
    $this->actingAs(aiRulesAdmin())->post(route('admin.properties.ai-rules.versions.restore', [$property->code, $live->id]))->assertNotFound();
});
