<?php

use App\Actions\AiAssistant\PublishAiTemplate;
use App\Actions\AiAssistant\StartPropertyAiRules;
use App\Data\AiAssistant\AiTestCaseTurnData;
use App\Enums\AiRuleTrigger;
use App\Enums\AiTemplateStatus;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\AiTestCaseTurn;
use App\Models\AiThread;
use App\Models\Property;
use App\Models\User;
use App\Services\AiAssistant\AiRuleLineBuilder;
use App\Services\AiAssistant\AiRulePublishChecks;
use App\Services\AiAssistant\AiTemplateUpdateComparison;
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

/**
 * The draft of Default v2 the migration made.
 */
function defaultAiTemplateDraft(): AiRuleVersion
{
    return AiRuleVersion::query()
        ->whereHas('template', fn ($query) => $query->where('key', AiTemplate::DEFAULT_KEY))
        ->draft()
        ->sole();
}

test('a property with no lines is told Default v1 word for word, in order', function () {
    $thread = AiThread::factory()->for(conciergeQuoteSetup()['property'])->create();
    $wordings = defaultAiTemplateVersion()->rules()->with('blocks')->orderBy('position')->get()
        ->map(fn (AiRule $rule): string => '- '.$rule->blocks->sole()->wording);

    $rules = Str::before(Str::after(app(AssistantInstructions::class)->for($thread), "# Rules\n\n"), "\n\n");

    expect($wordings)->toHaveCount(13)
        ->and($rules)->toBe($wordings->implode("\n"));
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

test('Default is available, with v1 published and v2 as its draft', function () {
    $template = AiTemplate::query()->where('key', AiTemplate::DEFAULT_KEY)->sole();

    expect($template->status)->toBe(AiTemplateStatus::Available)
        ->and(defaultAiTemplateVersion()->published_at)->not->toBeNull()
        ->and($template->versions()->count())->toBe(2)
        ->and(defaultAiTemplateDraft()->published_at)->toBeNull();
});

test('Default v2 keeps 10 rules of v1 word for word, with their keys and locks', function () {
    $builder = app(AiRuleLineBuilder::class);
    $always = fn (AiRuleVersion $version): array => $version->rules()->with(['blocks.needs', 'connections'])->get()
        ->filter(fn (AiRule $rule): bool => $rule->trigger === AiRuleTrigger::Always)
        ->mapWithKeys(fn (AiRule $rule): array => [$rule->key => [$rule->is_locked, $builder->line($rule)]])
        ->all();

    $kept = $always(defaultAiTemplateDraft());
    $v1 = $always(defaultAiTemplateVersion());

    expect($kept)->toHaveCount(10)
        ->and($kept)->toBe(array_intersect_key($v1, $kept))
        ->and(array_filter(array_diff_key($v1, $kept), fn (array $rule): bool => $rule[0]))->toBe([]);
});

test('Default v2 gives these lines for what a guest asks, and can be published', function () {
    $draft = defaultAiTemplateDraft();
    $lines = array_column(app(AiRuleLineBuilder::class)->forVersion($draft), 'text');

    expect(array_slice($lines, 10))->toBe([
        'When the guest asks for a room to stay in, its price or free dates: first make sure you know the arrival date, the departure date, the number of adults and the age of each child, if children are coming, and ask for the missing ones; then call CheckRoomsAndPrices; when it finds something, offer what it returns and ask which one they want; when it finds nothing, follow its note: suggest other dates, or hand over.',
        'When the guest chooses a room and plan that has no link yet: first make sure you know the arrival date, the departure date, the number of adults and the room and plan, and ask for the missing ones; then call SendQuoteLink, then say the link is ready, with its room, plan and dates, and that nothing is booked until they book on it.',
        'When the guest changes the dates, the party or the room of a link you sent: treat it as a new search, because a quote link is not a booking, then call CheckRoomsAndPrices; when it finds something, ask them to confirm before you send a new link; when it finds nothing, say so and suggest other dates.',
        'When the guest asks to cancel, change or refund a stay that is already booked: call HandOver, then send only the handover message, worded as a local front desk would say it.',
        'When the guest asks about their own booking or bill: call ReadMyStay; when it finds something, answer only from what it returns; when it finds nothing, call HandOver.',
        'When the guest asks for cleaning, towels or a repair, or makes a complaint: repeat the request in one short sentence and ask for a yes, then if they say yes, call MakeGuestRequest; when it finds something, say it was sent; when it finds nothing, tell them what its note says.',
        'When the guest asks a broad question, such as what to know before booking: sum up the key facts (times, deposit, house rules) instead of handing over.',
    ])->and(app(AiRulePublishChecks::class)->problems($draft))->toBe([]);
});

test('a property on Default v1 gets 5 new rules, 2 changed and 1 removed from v2', function () {
    $property = Property::factory()->create();
    app(StartPropertyAiRules::class)($property);
    $draft = defaultAiTemplateDraft();
    app(PublishAiTemplate::class)(User::factory()->admin()->create(), $draft->template, $draft->updated_at->toIso8601String());

    $changes = app(AiTemplateUpdateComparison::class)->changes(AiRuleVersion::query()->where('property_id', $property->id)->sole())['changes'];

    expect(array_count_values(array_map(fn (array $change): string => $change['kind']->name, $changes)))
        ->toEqual(['New' => 5, 'Changed' => 2, 'Removed' => 1]);
});

test('the v2 migration leaves a Default that already has a draft alone', function () {
    $draft = defaultAiTemplateDraft();
    $draft->rules()->delete();

    (require database_path('migrations/2026_12_16_080000_draft_default_ai_template_v2.php'))->up();

    expect(AiRuleVersion::query()->where('ai_template_id', $draft->ai_template_id)->count())->toBe(2)
        ->and($draft->rules()->count())->toBe(0);
});

test('Default has the eval cases, and each one can be saved on the case page', function () {
    $this->actingAs(User::factory()->admin()->create());
    $template = AiTemplate::query()->where('key', AiTemplate::DEFAULT_KEY)->sole();
    $cases = $template->testCases()->with('turns.checks.words')->get();
    expect($cases)->toHaveCount(75)
        ->and($cases->pluck('position')->all())->toBe(range(1, 75))
        ->and($cases->pluck('group_name')->unique()->count())->toBe(16);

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
