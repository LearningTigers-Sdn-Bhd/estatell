<?php

use App\Enums\AiTemplateStatus;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\AiThread;
use App\Services\AiAssistant\AiRuleLineBuilder;
use App\Services\AiAssistant\AssistantInstructions;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';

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
    $instructions = app(AssistantInstructions::class)->for($thread);
    $todaysRules = Str::before(Str::after($instructions, "# Rules\n\n"), "\n\n");

    $lines = app(AiRuleLineBuilder::class)->forVersion(defaultAiTemplateVersion());
    $defaultRules = implode("\n", array_map(fn (array $line): string => '- '.$line['text'], $lines));

    expect($lines)->toHaveCount(13)
        ->and($defaultRules)->toBe($todaysRules);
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
