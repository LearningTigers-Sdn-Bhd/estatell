<?php

use App\Actions\AiAssistant\StartPropertyAiRules;
use App\Actions\Platform\SetPropertyFeature;
use App\Enums\PlatformFeature;
use App\Features\AiAssistant;
use App\Models\AiRule;
use App\Models\AiRuleLine;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Models\User;
use App\Services\AiAssistant\AiRuleLineBuilder;
use App\Services\AiAssistant\PropertyAiRuleLines;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * The text of a property's saved rule lines, in order.
 *
 * @return list<string>
 */
function savedAiRuleLineTexts(Property $property): array
{
    return AiRuleLine::query()->where('property_id', $property->id)->orderBy('position')->pluck('text')->all();
}

test('starting puts the property on Default with its editable rules copied', function () {
    $property = Property::factory()->create();
    $default = app(PropertyAiRuleLines::class)->defaultVersion();

    expect(app(StartPropertyAiRules::class)($property))->toBeTrue();

    $version = AiRuleVersion::query()->where('property_id', $property->id)->with('rules.blocks')->sole();
    $editable = $default->rules()->where('is_locked', false)->get();

    expect($version->number)->toBe(1)
        ->and($version->published_at)->not->toBeNull()
        ->and($version->based_on_version_id)->toBe($default->id)
        ->and($version->rules->pluck('key')->all())->toBe($editable->pluck('key')->all())
        ->and($version->rules->every(fn (AiRule $rule): bool => ! $rule->is_locked && $rule->blocks->count() === 1))->toBeTrue()
        ->and(savedAiRuleLineTexts($property))->toBe(array_column(app(AiRuleLineBuilder::class)->forVersion($default), 'text'))
        ->and(savedAiRuleLineTexts($property))->toHaveCount(13);
});

test('starting a property that already has rules changes nothing', function () {
    $property = Property::factory()->create();
    app(StartPropertyAiRules::class)($property);

    expect(app(StartPropertyAiRules::class)($property))->toBeFalse()
        ->and(AiRuleVersion::query()->where('property_id', $property->id)->count())->toBe(1);
});

test('starting does nothing when there is no Default', function () {
    $property = Property::factory()->create();
    removeDefaultAiTemplate();

    expect(app(StartPropertyAiRules::class)($property))->toBeFalse()
        ->and(AiRuleVersion::query()->where('property_id', $property->id)->exists())->toBeFalse();
});

test('turning the AI assistant on starts the rules and another feature does not', function () {
    $admin = User::factory()->admin()->create();
    $aiProperty = Property::factory()->create();
    $posProperty = Property::factory()->create();

    app(SetPropertyFeature::class)($admin, $aiProperty, PlatformFeature::AiAssistant, true);
    app(SetPropertyFeature::class)($admin, $posProperty, PlatformFeature::Pos, true);

    expect(AiRuleVersion::query()->where('property_id', $aiProperty->id)->exists())->toBeTrue()
        ->and(AiRuleVersion::query()->where('property_id', $posProperty->id)->exists())->toBeFalse();
});

test('the data migration puts AI properties on Default v1 and skips the rest', function () {
    $aiProperty = Property::factory()->create();
    $offProperty = Property::factory()->create();
    $startedProperty = Property::factory()->create();
    Feature::for($aiProperty)->activate(AiAssistant::class);
    Feature::for($startedProperty)->activate(AiAssistant::class);
    $ownVersion = AiRuleVersion::factory()->forProperty($startedProperty)->published()->create();

    $migration = require database_path('migrations/2026_12_15_020225_start_ai_rules_for_ai_properties.php');
    $migration->up();

    $default = app(PropertyAiRuleLines::class)->defaultVersion();
    $version = AiRuleVersion::query()->where('property_id', $aiProperty->id)->sole();

    expect($version->based_on_version_id)->toBe($default->id)
        ->and($version->rules()->count())->toBe(7)
        ->and(savedAiRuleLineTexts($aiProperty))->toBe(array_column(app(AiRuleLineBuilder::class)->forVersion($default), 'text'))
        ->and(AiRuleVersion::query()->where('property_id', $offProperty->id)->exists())->toBeFalse()
        ->and(AiRuleVersion::query()->where('property_id', $startedProperty->id)->sole()->is($ownVersion))->toBeTrue();
});
