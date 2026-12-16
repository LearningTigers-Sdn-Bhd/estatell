<?php

use App\Data\AiAssistant\AiTestCaseTurnData;
use App\Enums\AiTemplateStatus;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\AiTestCaseTurn;
use App\Models\AiThread;
use App\Models\User;
use App\Services\AiAssistant\AiTestDates;
use App\Services\AiAssistant\AssistantInstructions;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';
require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * The published v1 of the Default template the migration made.
 */
function defaultAiTemplateVersion(): AiRuleVersion
{
    return AiRuleVersion::query()
        ->whereHas('template', fn ($query) => $query->where('key', AiTemplate::DEFAULT_KEY))
        ->where('number', 1)
        ->sole();
}

test('Default v1 gives the same rules text as today\'s instructions, character for character', function () {
    $thread = AiThread::factory()->for(conciergeQuoteSetup()['property'])->create();
    $rulesSection = fn (): string => Str::before(Str::after(app(AssistantInstructions::class)->for($thread), "# Rules\n\n"), "\n\n");

    $fromDefault = $rulesSection();
    removeDefaultAiTemplate();
    $fixedText = $rulesSection();

    expect(substr_count($fixedText, "\n- ") + 1)->toBe(13)
        ->and($fromDefault)->toBe($fixedText);
});

test('Default v1 locks the safety rules and leaves the rest editable', function () {
    $rules = defaultAiTemplateVersion()->rules()->with('blocks')->get();

    $locked = $rules->filter(fn (AiRule $rule): bool => $rule->is_locked)
        ->map(fn (AiRule $rule): string => $rule->blocks->sole()->name)
        ->values()
        ->all();

    expect($locked)->toBe([
        'Only this property',
        'Facts and tools only',
        'Never invent',
        'Never promise',
        'No Wi-Fi password',
        'Only the guest\'s message',
    ])->and($rules->reject(fn (AiRule $rule): bool => $rule->is_locked))->toHaveCount(7);
});

test('Default is available, with v1 published and no draft', function () {
    $template = AiTemplate::query()->where('key', AiTemplate::DEFAULT_KEY)->sole();

    expect($template->status)->toBe(AiTemplateStatus::Available)
        ->and(defaultAiTemplateVersion()->published_at)->not->toBeNull()
        ->and($template->versions()->draft()->exists())->toBeFalse();
});

test('Default has the eval cases, and each one can be saved on the case page', function () {
    $this->actingAs(User::factory()->admin()->create());
    $template = AiTemplate::query()->where('key', AiTemplate::DEFAULT_KEY)->sole();
    $cases = $template->testCases()->with('turns.checks.words')->get();
    expect($cases)->toHaveCount(72)
        ->and($cases->pluck('position')->all())->toBe(range(1, 72))
        ->and($cases->pluck('group_name')->unique()->count())->toBe(15);

    foreach ($cases as $case) {
        $this->put(route('admin.ai-templates.tests.update', [$template, $case]), [
            'updated_at' => $case->updated_at->toIso8601String(),
            'name' => $case->name,
            'group_name' => $case->group_name,
            'place' => $case->place->value,
            'teen_age_group' => $case->teen_age_group,
            'max_quote_rooms' => $case->max_quote_rooms,
            'turns' => $case->turns->map(fn (AiTestCaseTurn $turn): array => collect(AiTestCaseTurnData::fromModel($turn)->toArray())->mapWithKeys(fn (mixed $value, string $key): array => [Str::snake($key) => $value])->all())->all(),
        ])->assertSessionHasNoErrors();
    }
});

test('the dates of the Default cases are tokens that can be written', function () {
    $dates = app(AiTestDates::class);
    $turns = AiTestCaseTurn::query()->with('checks.words')->get();
    $texts = $turns->flatMap(fn (AiTestCaseTurn $turn): array => [$turn->message, (string) $turn->judge_rule, ...$turn->checks->flatMap->words->pluck('word')]);

    expect($texts->filter(fn (string $text): bool => $dates->hasFixedDate($text))->all())->toBe([])
        ->and($texts->filter(fn (string $text): bool => str_contains($dates->expand($text, now()->toImmutable()), '{in '))->all())->toBe([]);
});
