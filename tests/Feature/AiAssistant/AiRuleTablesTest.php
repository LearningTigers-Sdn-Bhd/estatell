<?php

use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleBlockNeed;
use App\Models\AiRuleConnection;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Runs the write in a savepoint, so a refused write does not abort the test's transaction.
 *
 * @param  Closure(): mixed  $write
 */
function attemptAiRuleWrite(Closure $write): void
{
    DB::transaction($write);
}

test('a version belongs to exactly one of a template and a property', function () {
    $template = AiTemplate::factory()->create();
    $property = Property::factory()->create();

    expect(fn () => attemptAiRuleWrite(fn () => AiRuleVersion::factory()->create(['ai_template_id' => $template->id, 'property_id' => $property->id])))
        ->toThrow(QueryException::class)
        ->and(fn () => attemptAiRuleWrite(fn () => AiRuleVersion::factory()->create(['ai_template_id' => null, 'property_id' => null])))
        ->toThrow(QueryException::class);
});

test('a version has a number exactly when it is published', function () {
    $template = AiTemplate::factory()->create();

    expect(fn () => attemptAiRuleWrite(fn () => AiRuleVersion::factory()->forTemplate($template)->create(['number' => 1])))
        ->toThrow(QueryException::class)
        ->and(fn () => attemptAiRuleWrite(fn () => AiRuleVersion::factory()->forTemplate($template)->create(['published_at' => now()])))
        ->toThrow(QueryException::class);
});

test('a template and a property each have at most one draft', function () {
    $template = AiTemplate::factory()->create();
    $property = Property::factory()->create();
    $before = AiRuleVersion::query()->draft()->count();
    AiRuleVersion::factory()->forTemplate($template)->draft()->create();
    AiRuleVersion::factory()->forProperty($property)->draft()->create();

    expect(fn () => attemptAiRuleWrite(fn () => AiRuleVersion::factory()->forTemplate($template)->draft()->create()))
        ->toThrow(QueryException::class)
        ->and(fn () => attemptAiRuleWrite(fn () => AiRuleVersion::factory()->forProperty($property)->draft()->create()))
        ->toThrow(QueryException::class);

    AiRuleVersion::factory()->forTemplate()->draft()->create();
    AiRuleVersion::factory()->forProperty()->draft()->create();

    expect(AiRuleVersion::query()->draft()->count() - $before)->toBe(4);
});

test('published versions number up per template and per property', function () {
    $template = AiTemplate::factory()->create();
    $property = Property::factory()->create();

    $first = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $second = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $propertyFirst = AiRuleVersion::factory()->forProperty($property, $second)->published()->create();

    expect([$first->number, $second->number, $propertyFirst->number])->toBe([1, 2, 1])
        ->and($propertyFirst->basedOn->is($second))->toBeTrue()
        ->and(fn () => attemptAiRuleWrite(fn () => AiRuleVersion::factory()->forTemplate($template)->published(2)->create()))
        ->toThrow(QueryException::class);
});

test('a rule key is unique in a version and shared across versions', function () {
    $rule = AiRule::factory()->create();

    AiRule::factory()->create(['key' => $rule->key]);

    expect(fn () => attemptAiRuleWrite(fn () => AiRule::factory()->create(['ai_rule_version_id' => $rule->ai_rule_version_id, 'key' => $rule->key])))
        ->toThrow(QueryException::class);
});

test('a block exit takes one arrow', function () {
    $rule = AiRule::factory()->create();
    [$from, $to, $other] = AiRuleBlock::factory()->count(3)->for($rule, 'rule')->create();
    AiRuleConnection::factory()->between($from, $to, 'yes')->create();
    AiRuleConnection::factory()->between($from, $other, 'else')->create();

    expect(fn () => attemptAiRuleWrite(fn () => AiRuleConnection::factory()->between($from, $other, 'yes')->create()))
        ->toThrow(QueryException::class);
});

test('deleting a version deletes its rules, blocks, needs and arrows', function () {
    $version = AiRuleVersion::factory()->create();
    $rule = AiRule::factory()->for($version, 'version')->create();
    $need = AiRuleBlockNeed::factory()->create(['ai_rule_block_id' => AiRuleBlock::factory()->for($rule, 'rule')->create()->id]);
    AiRuleConnection::factory()->for($rule, 'rule')->create();

    $version->delete();

    expect(AiRule::query()->whereKey($rule->id)->exists())->toBeFalse()
        ->and(AiRuleBlock::query()->where('ai_rule_id', $rule->id)->exists())->toBeFalse()
        ->and(AiRuleBlockNeed::query()->whereKey($need->id)->exists())->toBeFalse()
        ->and(AiRuleConnection::query()->where('ai_rule_id', $rule->id)->exists())->toBeFalse();
});

test('a template with versions and a version a property is based on cannot be deleted', function () {
    $template = AiTemplate::factory()->create();
    $templateVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    AiRuleVersion::factory()->forProperty(basedOn: $templateVersion)->draft()->create();

    expect(fn () => attemptAiRuleWrite(fn () => $templateVersion->delete()))
        ->toThrow(QueryException::class)
        ->and(fn () => attemptAiRuleWrite(fn () => $template->delete()))
        ->toThrow(QueryException::class);
});
