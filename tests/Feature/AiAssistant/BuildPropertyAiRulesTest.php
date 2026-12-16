<?php

use App\Actions\AiAssistant\BuildPropertyAiRules;
use App\Enums\AiRuleBlockKind;
use App\Models\AiRule;
use App\Models\AiRuleLine;
use App\Models\AiRuleVersion;
use App\Models\Property;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/AiRuleSetup.php';

test('building replaces the property\'s lines and leaves other properties alone', function () {
    $property = Property::factory()->create();
    $other = Property::factory()->create();
    AiRuleLine::factory()->for($property)->create(['text' => 'Old line.']);
    AiRuleLine::factory()->for($other)->create(['text' => 'Other line.']);
    $version = AiRuleVersion::factory()->forProperty($property)->published()->create();
    addAlwaysAiRule($version, 'Keep replies short.', 1);
    addAlwaysAiRule($version, 'Mention the sunset deck.', 2);

    expect(app(BuildPropertyAiRules::class)($property))->toBeTrue()
        ->and(AiRuleLine::query()->where('property_id', $property->id)->orderBy('position')->pluck('text')->all())
        ->toBe(['Keep replies short.', 'Mention the sunset deck.'])
        ->and(AiRuleLine::query()->where('property_id', $other->id)->pluck('text')->all())->toBe(['Other line.']);
});

test('building locks the property before it reads the rules', function () {
    $property = Property::factory()->create();
    $version = AiRuleVersion::factory()->forProperty($property)->published()->create();
    addAlwaysAiRule($version, 'Keep replies short.', 1);
    DB::enableQueryLog();

    app(BuildPropertyAiRules::class)($property);

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->first())->toContain('"properties"')->toContain('for update')
        ->and($queries->search(fn (string $query): bool => str_contains($query, 'from "ai_rule_versions"')))->toBeGreaterThan(0);
});

test('a failed build keeps the old lines', function () {
    $property = Property::factory()->create();
    AiRuleLine::factory()->for($property)->create(['text' => 'Old line.']);
    $version = AiRuleVersion::factory()->forProperty($property)->published()->create();
    $rule = AiRule::factory()->for($version, 'version')->forQuestion('asks about weddings')->create();
    addAiRuleBlock($rule, AiRuleBlockKind::Step, 'hand over');

    expect(app(BuildPropertyAiRules::class)($property))->toBeFalse()
        ->and(AiRuleLine::query()->where('property_id', $property->id)->pluck('text')->all())->toBe(['Old line.']);
});

test('a property with no published rules keeps its lines', function () {
    $property = Property::factory()->create();
    AiRuleLine::factory()->for($property)->create(['text' => 'Old line.']);

    expect(app(BuildPropertyAiRules::class)($property))->toBeFalse()
        ->and(AiRuleLine::query()->where('property_id', $property->id)->pluck('text')->all())->toBe(['Old line.']);
});
