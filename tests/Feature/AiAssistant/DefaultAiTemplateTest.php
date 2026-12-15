<?php

use App\Enums\AiTemplateStatus;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\AiThread;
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
