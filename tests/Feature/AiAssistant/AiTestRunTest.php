<?php

use App\Actions\AiAssistant\PlayAiTestCase;
use App\Actions\AiAssistant\ReadyAiTestHotel;
use App\Actions\AiAssistant\StartAiTestRun;
use App\Ai\Agents\GuestReplyCheck;
use App\Ai\Agents\PropertyAssistant;
use App\Ai\Agents\TestReplyJudge;
use App\Enums\AiPlace;
use App\Enums\AiTestCheckKind;
use App\Enums\AiTestLineKind;
use App\Enums\AiTestResultStatus;
use App\Enums\AiTestRunStatus;
use App\Enums\AiTool;
use App\Jobs\RunAiTestCaseJob;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\AiTestCaseCheck;
use App\Models\AiTestCaseTurn;
use App\Models\AiTestCheckWord;
use App\Models\AiTestResult;
use App\Models\AiTestResultLine;
use App\Models\AiTestRun;
use App\Models\AiThread;
use App\Models\AiTurn;
use App\Models\PropertyAgeGroup;
use App\Models\User;
use App\Services\AiAssistant\AiTestCases;
use App\Services\AiAssistant\AiTestRuns;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Prompts\AgentPrompt;

require_once __DIR__.'/../Support/AiRuleSetup.php';

beforeEach(function () {
    config(['ai.eval_key' => 'sk-eval-1234']);
    GuestReplyCheck::fake(fn (): array => ['guest_only' => true, 'reply' => '']);
    TestReplyJudge::fake()->preventStrayPrompts();
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
    $this->template = AiTemplate::factory()->create(['name' => 'Resort']);
    $this->live = AiRuleVersion::factory()->forTemplate($this->template)->published()->create();
    addAlwaysAiRule($this->live, 'Live rule.', 1);
});

/**
 * A case with one guest message whose reply must say "3 pm".
 *
 * @param  array<string, mixed>  $attributes
 */
function runnableTestCase(array $attributes = [], ?string $judgeRule = null): AiTestCase
{
    $case = AiTestCase::factory()->for(test()->template, 'template')->create(['place' => AiPlace::ConciergeLobby, ...$attributes]);
    $turn = AiTestCaseTurn::factory()->for($case, 'testCase')->create(['message' => 'Check-in on {in 19 days}?', 'judge_rule' => $judgeRule]);
    $check = AiTestCaseCheck::factory()->for($turn, 'turn')->create(['kind' => AiTestCheckKind::SaysOneOf, 'tool' => null]);
    AiTestCheckWord::factory()->for($check, 'check')->create(['word' => '3 pm']);

    return $case;
}

/**
 * @param  array<string, mixed>  $body
 */
function startTestRun(array $body = []): TestResponse
{
    return test()->post(route('admin.ai-templates.test-runs.store', test()->template), $body)->assertRedirect();
}

test('a passed case keeps its chat as lines and leaves nothing on the hotel', function (AiPlace $place) {
    PropertyAssistant::fake(['From 3 pm.'])->preventStrayPrompts();
    $case = runnableTestCase(['place' => $place]);

    startTestRun();

    $result = $case->result()->sole();
    expect($result->status)->toBe(AiTestResultStatus::Passed)
        ->and([$result->runs_passed, $result->runs_total, $result->reason])->toBe([1, 1, null])
        ->and($result->lines->map(fn (AiTestResultLine $line): array => [$line->kind, $line->text, $line->passed])->all())->toBe([
            [AiTestLineKind::Guest, 'Check-in on 2 November 2026?', null],
            [AiTestLineKind::Reply, 'From 3 pm.', null],
            [AiTestLineKind::Check, 'reply says "3 pm".', true],
        ])
        ->and($result->run->status)->toBe(AiTestRunStatus::Finished)
        ->and($result->run->finished_at)->not->toBeNull()
        ->and(AiThread::query()->count())->toBe(0)
        ->and(AiTurn::query()->count())->toBe(0);
})->with([AiPlace::ConciergeLobby, AiPlace::ConciergeStay, AiPlace::Api]);

test('a failed case runs again and needs both retries', function (array $replies, AiTestResultStatus $status, int $passed, int $total) {
    PropertyAssistant::fake($replies)->preventStrayPrompts();
    $case = runnableTestCase();

    startTestRun();

    $result = $case->result()->sole();
    expect([$result->status, $result->runs_passed, $result->runs_total])->toBe([$status, $passed, $total])
        ->and($result->lines->pluck('attempt')->unique()->values()->all())->toBe(range(1, $total))
        ->and($result->reason)->toBe($status === AiTestResultStatus::Failed ? 'reply says none of "3 pm".' : null);
})->with([
    'both retries pass' => [['Noon.', 'At 3 pm.', 'At 3 pm.'], AiTestResultStatus::Passed, 2, 3],
    'the second retry fails' => [['Noon.', 'At 3 pm.', 'Noon.'], AiTestResultStatus::Failed, 1, 3],
    'the first retry fails' => [['Noon.', 'Noon.'], AiTestResultStatus::Failed, 0, 2],
]);

test('a case stops at the first message that fails', function () {
    PropertyAssistant::fake(['Noon.', 'Noon.'])->preventStrayPrompts();
    $case = runnableTestCase();
    AiTestCaseTurn::factory()->for($case, 'testCase')->create(['message' => 'Never sent', 'position' => 2]);

    startTestRun();

    expect($case->result()->sole()->lines->pluck('text'))->not->toContain('Never sent');
});

test('a case could not run when the AI or the judge does not answer', function (Closure $fake) {
    $fake();
    $case = runnableTestCase(judgeRule: 'Gives the time');

    startTestRun();

    $result = $case->result()->sole();
    expect($result->status)->toBe(AiTestResultStatus::CouldNotRun)
        ->and($result->reason)->toBe('The AI did not answer. Run it again.')
        ->and($result->run->status)->toBe(AiTestRunStatus::Finished);
})->with([
    'the AI' => [fn () => PropertyAssistant::fake(fn () => throw ProviderOverloadedException::forProvider('openai'))],
    'the judge' => [function () {
        PropertyAssistant::fake(['At 3 pm.']);
        TestReplyJudge::fake(fn () => throw ProviderOverloadedException::forProvider('openai'));
    }],
]);

test('a run tests the draft when there is one', function () {
    $draft = AiRuleVersion::factory()->forTemplate($this->template)->draft()->create();
    addAlwaysAiRule($draft, 'Draft rule.', 1);
    PropertyAssistant::fake(['At 3 pm.'])->preventStrayPrompts();
    runnableTestCase();

    startTestRun();

    PropertyAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 'Draft rule.')
        && ! str_contains((string) $prompt->agent->instructions(), 'Live rule.'));
    expect(AiTestRun::query()->sole()->ai_rule_version_id)->toBe($draft->id);
});

test('the hotel changes of a case do not reach the next one', function () {
    PropertyAssistant::fake(['At 3 pm.'])->preventStrayPrompts();
    $case = runnableTestCase(['teen_age_group' => true, 'max_quote_rooms' => 2]);
    app(ReadyAiTestHotel::class)();

    $attempt = app(PlayAiTestCase::class)($case, []);

    expect($attempt->passed)->toBeTrue()
        ->and(ReadyAiTestHotel::find()->settings->ai_max_quote_rooms)->toBe(4)
        ->and(PropertyAgeGroup::query()->where('label', 'Teen')->exists())->toBeFalse();
});

test('a run takes the cases asked for and replaces only their results', function (Closure $body, array $expected) {
    Queue::fake();
    $cases = collect([['Passed', 'Facts', AiTestResultStatus::Passed], ['Failed', 'Facts', AiTestResultStatus::Failed], ['Stopped', 'Children', AiTestResultStatus::CouldNotRun], ['New', 'Children', null]])
        ->mapWithKeys(function (array $row): array {
            $case = runnableTestCase(['name' => $row[0], 'group_name' => $row[1]]);

            if ($row[2] !== null) {
                AiTestResult::factory()->for($case, 'testCase')->for(AiTestRun::factory()->for($this->live, 'version'), 'run')->create(['status' => $row[2]]);
            }

            return [$row[0] => $case];
        });

    startTestRun($body($cases));

    $run = AiTestRun::query()->latest('id')->first();
    expect($run->results()->with('testCase')->get()->pluck('testCase.name')->all())->toBe($expected)
        ->and($run->results()->pluck('status')->unique()->all())->toBe([AiTestResultStatus::Queued])
        ->and(AiTestResult::query()->count())->toBe(collect(['Passed', 'Failed', 'Stopped', ...$expected])->unique()->count())
        ->and(AiTestRun::query()->whereDoesntHave('results')->count())->toBe(0);
    Queue::assertPushedOn('ai-tests', RunAiTestCaseJob::class);
    Queue::assertPushed(RunAiTestCaseJob::class, count($expected));
})->with([
    'all' => [fn () => [], ['Passed', 'Failed', 'Stopped', 'New']],
    'failed' => [fn () => ['failed' => true], ['Failed', 'Stopped']],
    'a group' => [fn () => ['group' => 'Children'], ['Stopped', 'New']],
    'one case' => [fn ($cases) => ['case' => $cases['New']->id], ['New']],
]);

test('a run does not start while another is going, without cases, or without a key', function () {
    Queue::fake();
    startTestRun()->assertInertiaFlash('toast.type', 'error');

    $other = AiTestCase::factory()->create();
    startTestRun(['case' => $other->id])->assertInertiaFlash('toast.type', 'error');

    runnableTestCase();
    config(['ai.eval_key' => null]);
    startTestRun()->assertInertiaFlash('toast.message', 'Set AI_EVAL_OPENAI_KEY on the server to run tests.');
    expect(AiTestRun::query()->count())->toBe(0);

    config(['ai.eval_key' => 'sk-eval-1234']);
    startTestRun();
    startTestRun()->assertInertiaFlash('toast.type', 'error');
    expect(AiTestRun::query()->count())->toBe(1);
});

test('a run that lost its worker shows as stopped and does not block the next one', function () {
    Queue::fake();
    $case = runnableTestCase(['name' => 'First']);
    runnableTestCase(['name' => 'Second']);
    startTestRun();
    $this->travel(AiTestRun::STUCK_MINUTES + 1)->minutes();

    $this->get(route('admin.ai-templates.tests.index', $this->template))->assertInertia(fn (Assert $page) => $page
        ->where('template.run.isRunning', false)
        ->where('template.cases.0.result.badge.value', 'could-not-run'));

    startTestRun(['case' => $case->id]);

    expect(AiTestResult::query()->orderBy('ai_test_case_id')->pluck('status')->all())->toBe([AiTestResultStatus::Queued, AiTestResultStatus::CouldNotRun])
        ->and(AiTestRun::query()->active()->count())->toBe(1);
});

test('a run still finishes when a case is deleted or its job breaks', function () {
    Queue::fake();
    $deleted = runnableTestCase();
    $broken = runnableTestCase();
    startTestRun();
    $run = AiTestRun::query()->sole();
    [$first, $second] = $run->results()->orderBy('ai_test_case_id')->get()->all();

    (new RunAiTestCaseJob($run->id, $second->id))->failed();
    expect($run->refresh()->status)->toBe(AiTestRunStatus::Running);

    $deleted->delete();
    app()->call([new RunAiTestCaseJob($run->id, $first->id), 'handle']);

    expect($run->refresh()->status)->toBe(AiTestRunStatus::Finished)
        ->and($broken->result()->sole()->status)->toBe(AiTestResultStatus::CouldNotRun);
});

test('the hotel is not refreshed while a run is going', function () {
    Queue::fake();
    runnableTestCase();
    app(StartAiTestRun::class)($this->admin, $this->template);
    $hotel = ReadyAiTestHotel::find();
    $hotel->settings->forceFill(['ai_max_quote_rooms' => 7])->save();

    expect(app(ReadyAiTestHotel::class)()->settings->ai_max_quote_rooms)->toBe(7);

    AiTestRun::query()->update(['status' => AiTestRunStatus::Finished]);
    expect(app(ReadyAiTestHotel::class)()->settings->ai_max_quote_rooms)->toBe(4);
});

test('the list and the case page show the last run', function () {
    $run = AiTestRun::factory()->for($this->live, 'version')->create(['cost_micros' => 52_000]);
    $retried = runnableTestCase(['name' => 'Retried']);
    AiTestResult::factory()->for($retried, 'testCase')->for($run, 'run')->create(['runs_passed' => 2, 'runs_total' => 3]);
    $failed = runnableTestCase(['name' => 'Failed']);
    AiTestResult::factory()->for($failed, 'testCase')->for($run, 'run')->create(['status' => AiTestResultStatus::Failed, 'reason' => 'reply says none of "3 pm".']);
    runnableTestCase(['name' => 'New']);

    $this->get(route('admin.ai-templates.tests.index', $this->template))->assertInertia(fn (Assert $page) => $page
        ->where('template.run', ['isRunning' => false, 'done' => 2, 'total' => 2, 'finishedAt' => now()->toIso8601String(), 'cost' => '0.05'])
        ->where('template.cases.0.result.badge.label', 'Passed 2 of 3')
        ->where('template.cases.1.result.needsAttention', true)
        ->where('template.cases.1.result.reason', 'reply says none of "3 pm".')
        ->where('template.cases.2.result', null));

    $this->get(route('admin.ai-templates.tests.edit', [$this->template, $failed]))->assertInertia(fn (Assert $page) => $page
        ->where('page.result.badge.value', 'failed')
        ->where('page.isRunning', false)
        ->where('page.hasKey', true));
});

test('only an admin can start a run', function () {
    runnableTestCase();
    $this->actingAs(User::factory()->owner()->create());

    $this->post(route('admin.ai-templates.test-runs.store', $this->template))->assertNotFound();

    expect(AiTestRun::query()->count())->toBe(0);
});

test('a result is old once the rules or the case are saved, but not after a publish or a move', function () {
    PropertyAssistant::fake(['At 3 pm.', 'At 3 pm.', 'At 3 pm.', 'At 3 pm.'])->preventStrayPrompts();
    $draft = AiRuleVersion::factory()->forTemplate($this->template)->draft()->create();
    addAlwaysAiRule($draft, 'Draft rule.', 1);
    $first = runnableTestCase(['name' => 'First', 'group_name' => 'Facts']);
    runnableTestCase(['name' => 'Second', 'group_name' => 'Facts']);
    $this->travel(1)->minutes();
    startTestRun();
    $this->travel(1)->minutes();
    $isOutdated = fn (): array => collect(app(AiTestCases::class)->rows($this->template->fresh()))->mapWithKeys(fn ($row): array => [$row->name => $row->result->isOutdated])->all();

    $this->put(route('admin.ai-templates.tests.move', [$this->template, $first]), ['direction' => 'down']);
    $this->post(route('admin.ai-templates.publish', $this->template), ['draft_updated_at' => $draft->fresh()->updated_at->toIso8601String()])->assertSessionHasNoErrors();
    expect($draft->fresh()->number)->toBe(2)
        ->and($isOutdated())->toBe(['Second' => false, 'First' => false]);

    $first->fresh()->touch();
    expect($isOutdated())->toBe(['Second' => false, 'First' => true]);

    startTestRun();
    expect($isOutdated())->toBe(['Second' => false, 'First' => false]);

    AiRuleVersion::factory()->forTemplate($this->template)->draft()->create();
    expect($isOutdated())->toBe(['Second' => true, 'First' => true]);
});

test('the publish confirm warns about failed cases and cases to run', function () {
    $draft = AiRuleVersion::factory()->forTemplate($this->template)->draft()->create();
    $warnings = fn (): array => app(AiTestRuns::class)->publishWarnings($this->template, $draft);
    expect($warnings())->toBe([]);

    $run = AiTestRun::factory()->for($draft, 'version')->create();
    $result = fn (AiTestResultStatus $status, AiTestRun $on) => AiTestResult::factory()->for(runnableTestCase(), 'testCase')->for($on, 'run')->create(['status' => $status]);
    $result(AiTestResultStatus::Passed, $run);
    expect($warnings())->toBe([]);

    $result(AiTestResultStatus::Failed, $run);
    $result(AiTestResultStatus::Failed, $run);
    runnableTestCase();
    expect($warnings())->toBe(['2 test cases failed on their last run.', '1 test case has not run since your last changes.']);

    $result(AiTestResultStatus::CouldNotRun, $run);
    $result(AiTestResultStatus::Failed, AiTestRun::factory()->for($this->live, 'version')->create());
    $result(AiTestResultStatus::Queued, AiTestRun::factory()->for($draft, 'version')->create(['status' => AiTestRunStatus::Running]));
    expect($warnings())->toBe(['Tests are still running.', '2 test cases failed on their last run.', '3 test cases have not run since your last changes.']);

    $this->get(route('admin.ai-templates.show', $this->template))->assertInertia(fn (Assert $page) => $page->has('template.testWarnings', 3));
});

test('view chat shows each play with its tools and checks', function () {
    PropertyAssistant::fake(['Noon.', 'At 3 pm.', 'Noon.'])->preventStrayPrompts();
    $case = runnableTestCase(['name' => 'Check-in', 'place' => AiPlace::Api]);
    $chat = fn (): TestResponse => $this->getJson(route('admin.ai-templates.tests.chat', [$this->template, $case]));
    $chat()->assertNotFound();

    startTestRun();
    AiTestResultLine::factory()->for($case->result()->sole(), 'result')->create(['attempt' => 3, 'kind' => AiTestLineKind::Tool, 'text' => 'HandOver']);

    $chat()->assertOk()
        ->assertJson(['name' => 'Check-in', 'place' => 'WhatsApp', 'isPlainText' => true, 'result' => ['badge' => ['value' => 'failed'], 'isOutdated' => false]])
        ->assertJsonPath('runs.*.passed', [false, true, false])
        ->assertJsonPath('runs.0.lines', [
            ['kind' => 'guest', 'text' => 'Check-in on 2 November 2026?', 'passed' => null],
            ['kind' => 'reply', 'text' => 'Noon.', 'passed' => null],
            ['kind' => 'check', 'text' => 'reply says none of "3 pm".', 'passed' => false],
        ])
        ->assertJsonPath('runs.2.lines.3.text', AiTool::HandOver->label());

    $this->getJson(route('admin.ai-templates.tests.chat', [AiTemplate::factory()->create(), $case]))->assertNotFound();
    $this->actingAs(User::factory()->owner()->create());
    $chat()->assertNotFound();
});

test('view chat marks the play the AI did not answer', function () {
    PropertyAssistant::fake(fn () => throw ProviderOverloadedException::forProvider('openai'));
    $case = runnableTestCase();

    startTestRun();

    $this->getJson(route('admin.ai-templates.tests.chat', [$this->template, $case]))
        ->assertJsonPath('runs.*.passed', [null])
        ->assertJsonPath('result.reason', 'The AI did not answer. Run it again.');
});
