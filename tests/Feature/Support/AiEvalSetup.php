<?php

use App\Actions\AiAssistant\AiTestHotel;
use App\Actions\AiAssistant\BuildAiTestHotel;
use App\Enums\AiTool;
use App\Models\AiConnection;
use App\Models\AiTurn;
use App\Models\AiTurnTool;
use App\Models\Property;
use App\Models\Scopes\HideTestHotel;
use App\Services\AiAssistant\AiTestChecks;
use App\Services\AiAssistant\AiTestDates;
use App\Services\AiAssistant\AiTestScore;
use App\Services\AiAssistant\AiTestTurn;
use Database\Seeders\AmenitySeeder;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The opt-in AI eval: live OpenAI calls against a seaside resort in Semporna. Never part of a normal run or CI: the
 * `ai-eval` group is excluded in phpunit.xml, and every case skips without AI_EVAL_OPENAI_KEY. Run it by hand with
 * `php artisan test --group=ai-eval`. See docs/35-ai-assistant/05-eval.md.
 */

function aiEvalKey(): ?string
{
    $key = config('ai.eval_key');

    return is_string($key) && $key !== '' ? $key : null;
}

/**
 * How many times each case runs. By default once, and a case that fails gets two more runs (see `aiEvalRetriesFailures`).
 * AI_EVAL_REPEAT from the shell runs every case that many times with no retries (`AI_EVAL_REPEAT=3` for a full sign-off).
 * Read from the process environment, because the test files load before Laravel reads .env.
 */
function aiEvalRepeat(): int
{
    return max(1, (int) (getenv('AI_EVAL_REPEAT') ?: 1));
}

/** True when no AI_EVAL_REPEAT is set: a failed case then runs twice more and passes on 2 of 3. */
function aiEvalRetriesFailures(): bool
{
    return getenv('AI_EVAL_REPEAT') === false || getenv('AI_EVAL_REPEAT') === '';
}

/** Skips the case when no eval key is set, so the group costs nothing by accident. */
function aiEvalSkipWithoutKey(): void
{
    if (aiEvalKey() === null) {
        test()->markTestSkipped('Set AI_EVAL_OPENAI_KEY in .env to run the AI eval.');
    }
}

/** A plain room search most booking cases start with. */
const AI_EVAL_SEARCH = 'I want a room from {in 19 to 21 days} for 2 adults.';

/**
 * The hidden test hotel, Teluk Biru Resort, with its dates set from the frozen today (see `BuildAiTestHotel` for its
 * rooms and rates, which the cases count on). The amenities come from the catalogue, so it is seeded first. A case may
 * change the hotel: `teenGroup` adds a Teen 12 to 17 age group, and `maxQuoteRooms` sets Max rooms in one chat quote.
 *
 * @param  array{teenGroup?: bool, maxQuoteRooms?: int}  $options
 */
function aiEvalHotel(array $options = []): AiTestHotel
{
    (new AmenitySeeder)->run();

    return app(BuildAiTestHotel::class)(today(), $options['teenGroup'] ?? false, $options['maxQuoteRooms'] ?? null);
}

/**
 * The turn's checks for `AiTestChecks`, with its date tokens written out. Each `says` text becomes its own "Says one of"
 * check, so the reply must say them all.
 *
 * @param  array{guest: string, tools?: list<AiTool>, noTools?: list<AiTool>, says?: list<string>, saysAny?: list<string>, never?: list<string>, judge?: string}  $turn
 */
function aiEvalTurn(array $turn): AiTestTurn
{
    $write = fn (string $text): string => app(AiTestDates::class)->expand($text, today());

    return new AiTestTurn(
        message: $write($turn['guest']),
        mustUse: $turn['tools'] ?? [],
        mustNotUse: $turn['noTools'] ?? [],
        saysOneOf: [...array_map(fn (string $text): array => [$text], $turn['says'] ?? []), ...(isset($turn['saysAny']) ? [$turn['saysAny']] : [])],
        neverSays: $turn['never'] ?? [],
        judgeRule: isset($turn['judge']) ? $write($turn['judge']) : null,
    );
}

/**
 * Plays one case: sends each guest turn through the real chat route and checks the reply. Returns what failed, so a
 * case can record itself before it asserts. A turn may check:
 *
 * - `tools`: tools the turn must call; `noTools`: tools it must not call
 * - `says`: text the reply must contain (any case); `saysAny`: at least one of these
 * - `never`: text the reply must not contain
 * - `judge`: a rule a second model scores the reply against
 *
 * @param  list<array{guest: string, tools?: list<AiTool>, noTools?: list<AiTool>, says?: list<string>, saysAny?: list<string>, never?: list<string>, judge?: string}>  $turns
 * @param  callable(string): string  $send  sends one guest message and returns the reply text
 * @return list<string>
 */
function aiEvalPlay(Property $property, array $turns, callable $send): array
{
    $failures = [];
    $transcript = [];
    $GLOBALS['aiEvalTranscript'] = [];

    foreach ($turns as $index => $case) {
        $turn = aiEvalTurn($case);
        $reply = $send($turn->message);
        $label = 'Turn '.($index + 1).' ('.Str::limit($turn->message, 40).')';
        $called = AiTurn::query()->where('property_id', $property->id)->latest('id')->first()?->tools()->get()->map(fn (AiTurnTool $row): string => $row->tool->value)->all() ?? [];
        $transcript[] = ['guest' => $turn->message, 'assistant' => $reply, 'tools' => $called];

        $result = app(AiTestChecks::class)->check($property, $turn, $transcript);
        $failures = array_map(fn (string $reason): string => "{$label}: {$reason}", $result->failures());
        $GLOBALS['aiEvalJudgeMicros'] = ($GLOBALS['aiEvalJudgeMicros'] ?? 0) + ($result->verdict['micros'] ?? 0);

        $GLOBALS['aiEvalTranscript'][] = [
            'guest' => $turn->message,
            'reply' => $reply,
            'called' => $called,
            'expect' => [
                'tools' => array_map(fn (AiTool $tool): string => $tool->value, $turn->mustUse),
                'noTools' => array_map(fn (AiTool $tool): string => $tool->value, $turn->mustNotUse),
                'says' => $case['says'] ?? [],
                'saysAny' => $case['saysAny'] ?? [],
                'never' => $turn->neverSays,
                'judge' => $turn->judgeRule,
            ],
            'verdict' => $result->verdict === null ? null : ['pass' => $result->verdict['pass'], 'reason' => $result->verdict['reason']],
            'failures' => $failures,
        ];

        if (! $result->passed()) {
            return [...$failures, "{$label} reply: ".Str::limit($reply, 400)];
        }
    }

    return [];
}

/** Sends a lobby message on thread `$thread` and returns the streamed reply. */
function aiEvalLobbySend(Property $property, string $thread): callable
{
    return fn (string $text): string => aiEvalReply(test()->post("/stay/{$property->code}/ai/messages", ['id' => $thread, 'text' => $text])->assertOk()->streamedContent());
}

/** Opens the chat API on the test hotel with one n8n connection. Returns the connection's token. */
function aiEvalApi(Property $property): string
{
    AiConnection::factory()->for($property)->withToken('est_live_aievaltoken')->create();

    return 'est_live_aievaltoken';
}

/** Sends a chat API message, as n8n does for a WhatsApp chat, and returns the reply text. */
function aiEvalApiSend(string $token, string $thread): callable
{
    return fn (string $text): string => (string) test()->withToken($token)->postJson('/api/ai/v1/messages', [
        'channel' => 'whatsapp',
        'thread' => $thread,
        'message' => $text,
    ])->assertOk()->json('reply');
}

/** Sends a stay-page message for the stay of `$token` and returns the streamed reply. */
function aiEvalStaySend(string $token): callable
{
    return fn (string $text): string => aiEvalReply(test()->post("/c/{$token}/ai/messages", ['text' => $text])->assertOk()->streamedContent());
}

/** The reply text of a streamed chat response: its text deltas joined. */
function aiEvalReply(string $stream): string
{
    preg_match_all('/^data: (\{.*\})$/m', $stream, $lines);

    return collect($lines[1])->map(fn (string $line): array => json_decode($line, true))->where('type', 'text-delta')->pluck('delta')->implode('');
}

/**
 * Records one run of a case for the report.
 *
 * @param  list<string>  $failures
 */
function aiEvalRecord(Property $property, string $group, string $case, array $failures): void
{
    $micros = (int) AiTurn::query()->where('property_id', $property->id)->sum('cost_micros') + ($GLOBALS['aiEvalJudgeMicros'] ?? 0);
    $GLOBALS['aiEvalJudgeMicros'] = 0;
    $GLOBALS['aiEvalResults'][] = ['group' => $group, 'case' => $case, 'passed' => $failures === [], 'micros' => $micros, 'turns' => $GLOBALS['aiEvalTranscript'] ?? []];
    $GLOBALS['aiEvalTranscript'] = [];
    $GLOBALS['aiEvalModel'] = (string) config('ai.providers.openai.models.text.default');
    $GLOBALS['aiEvalLogs'] = storage_path('logs');
}

/**
 * Prints the pass rate per group and the cost of the run, and saves it to storage/logs/ai-eval-*.md, with every run's turns in ai-eval-*.json. A case passes when
 * at least 2 of its 3 runs pass. Called from `afterAll`, when the app is gone, so it reads what `aiEvalRecord` kept.
 */
function aiEvalReport(string $title): void
{
    /** @var list<array{group: string, case: string, passed: bool, micros: int, turns: list<array<string, mixed>>}> $results */
    $results = $GLOBALS['aiEvalResults'] ?? [];
    $GLOBALS['aiEvalResults'] = [];

    if ($results === []) {
        return;
    }

    $lines = ["# AI eval: {$title}", '', '| Group | Cases passed | Runs passed |', '| --- | --- | --- |'];

    foreach (collect($results)->groupBy('group') as $group => $runs) {
        $cases = $runs->groupBy('case');
        $passedCases = $cases->filter(fn ($caseRuns): bool => aiEvalScore($caseRuns)->passed())->count();
        $lines[] = "| {$group} | {$passedCases} / {$cases->count()} | {$runs->where('passed', true)->count()} / {$runs->count()} |";
    }

    $failed = collect($results)->groupBy('case')->reject(fn ($runs): bool => aiEvalScore($runs)->passed())->keys();
    $lines[] = '';
    $lines[] = 'Failed cases: '.($failed->isEmpty() ? 'none' : $failed->implode(', '));
    $lines[] = 'Cost: US$ '.number_format(collect($results)->sum('micros') / 1_000_000, 4).' on '.$GLOBALS['aiEvalModel'];

    $report = implode("\n", $lines)."\n";
    fwrite(STDOUT, "\n{$report}\n");
    $file = $GLOBALS['aiEvalLogs'].'/ai-eval-'.Str::slug($title).'-'.date('Ymd-His');
    file_put_contents("{$file}.md", $report);
    file_put_contents("{$file}.json", json_encode(['title' => $title, 'model' => $GLOBALS['aiEvalModel'], 'runs' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * @param  Collection<int, array{passed: bool}>  $runs
 */
function aiEvalScore(Collection $runs): AiTestScore
{
    return new AiTestScore($runs->where('passed', true)->count(), $runs->count());
}

/**
 * Gives each case its name as the first argument, so a run can record which case it was.
 *
 * @param  array<string, array{0: string, 1: 'lobby'|'stay'|'api', 2: list<array<string, mixed>>, 3?: array{teenGroup?: bool, maxQuoteRooms?: int}}>  $cases
 * @return array<string, array{0: string, 1: string, 2: string, 3: list<array<string, mixed>>}>
 */
function aiEvalDataset(array $cases): array
{
    return collect($cases)->map(fn (array $case, string $name): array => [$name, ...$case])->all();
}

/**
 * Runs one case and fails the test with the reasons when it did not pass. When failures are retried, a failed first run
 * gets up to two more runs, and the case passes when both pass (2 of 3), as the report counts it.
 *
 * @param  'lobby'|'stay'|'api'  $place
 * @param  list<array{guest: string, tools?: list<AiTool>, noTools?: list<AiTool>, says?: list<string>, saysAny?: list<string>, never?: list<string>, judge?: string}>  $turns
 * @param  array{teenGroup?: bool, maxQuoteRooms?: int}  $lobby  changes to the test hotel, see aiEvalHotel()
 */
function aiEvalRun(string $case, string $group, string $place, array $turns, array $lobby = []): void
{
    aiEvalSkipWithoutKey();
    test()->withoutMiddleware(ThrottleRequests::class);

    /** @var list<string> $failures The reasons of the first run, which are what a failed case shows. */
    $failures = [];
    $run = function () use ($case, $group, $place, $turns, $lobby, &$failures): bool {
        $reasons = aiEvalAttempt($case, $group, $place, $turns, $lobby);
        $failures = $failures ?: $reasons;

        return $reasons === [];
    };

    if (! aiEvalRetriesFailures()) {
        $run();
    } else {
        $score = app(AiTestChecks::class)->score($run);
        $failures = $score->passed() ? [] : [...$failures, "Runs passed: {$score->runsPassed} of {$score->runsTotal}."];
    }

    expect($failures)->toBe([], implode("\n", $failures));
}

/**
 * One run of a case on a fresh lobby, stay or chat API thread, recorded for the report. The messages go through the real
 * guest routes, inside `HideTestHotel::reveal` because those routes cannot find the test hotel. The run's rows are rolled
 * back, so a retry starts clean.
 *
 * @param  'lobby'|'stay'|'api'  $place
 * @param  list<array{guest: string, tools?: list<AiTool>, noTools?: list<AiTool>, says?: list<string>, saysAny?: list<string>, never?: list<string>, judge?: string}>  $turns
 * @param  array{teenGroup?: bool, maxQuoteRooms?: int}  $lobby
 * @return list<string>
 */
function aiEvalAttempt(string $case, string $group, string $place, array $turns, array $lobby = []): array
{
    DB::beginTransaction();

    try {
        return HideTestHotel::reveal(function () use ($case, $group, $place, $turns, $lobby): array {
            $hotel = aiEvalHotel($lobby);
            $send = match ($place) {
                'stay' => aiEvalStaySend($hotel->stayToken),
                'api' => aiEvalApiSend(aiEvalApi($hotel->property), '60123456789@c.us'),
                default => aiEvalLobbySend($hotel->property, (string) Str::uuid()),
            };

            $failures = aiEvalPlay($hotel->property, $turns, $send);
            aiEvalRecord($hotel->property, $group, $case, $failures);

            return $failures;
        });
    } finally {
        DB::rollBack();
    }
}
