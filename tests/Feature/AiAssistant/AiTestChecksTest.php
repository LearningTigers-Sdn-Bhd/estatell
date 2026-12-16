<?php

use App\Ai\Agents\TestReplyJudge;
use App\Enums\AiTool;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Services\AiAssistant\AiTestChecks;
use App\Services\AiAssistant\AiTestTurn;
use App\Services\AiAssistant\AiTestTurnResult;
use Carbon\CarbonImmutable;
use Laravel\Ai\Prompts\AgentPrompt;

/**
 * Checks "Check-in is from 3 PM." with CheckRoomsAndPrices called.
 */
function checkTestReply(AiTestTurn $turn): AiTestTurnResult
{
    $property = Property::factory()->has(PropertySetting::factory(), 'settings')->create();

    return app(AiTestChecks::class)->check($property, $turn, [
        ['guest' => 'Hi', 'assistant' => 'Hello from the hotel.', 'tools' => [AiTool::HandOver->value]],
        ['guest' => $turn->message, 'assistant' => 'Check-in is from 3 PM.', 'tools' => [AiTool::CheckRoomsAndPrices->value]],
    ]);
}

it('checks the tools and the words of the last reply', function (AiTestTurn $turn, array $failures) {
    TestReplyJudge::fake()->preventStrayPrompts();

    expect(checkTestReply($turn)->failures())->toBe($failures);
    TestReplyJudge::assertNeverPrompted();
})->with([
    'no checks' => fn () => [new AiTestTurn('When?'), []],
    'must use, used' => fn () => [new AiTestTurn('When?', mustUse: [AiTool::CheckRoomsAndPrices]), []],
    'must use, not used' => fn () => [new AiTestTurn('When?', mustUse: [AiTool::HandOver]), ['Did not use "Hand over". It used "Check rooms and prices".']],
    'must not use, not used' => fn () => [new AiTestTurn('When?', mustNotUse: [AiTool::HandOver]), []],
    'must not use, used' => fn () => [new AiTestTurn('When?', mustNotUse: [AiTool::CheckRoomsAndPrices]), ['Used "Check rooms and prices", which it must not.']],
    'says one of, in any case' => fn () => [new AiTestTurn('When?', saysOneOf: [['15:00', '3 pm']]), []],
    'says none of' => fn () => [new AiTestTurn('When?', saysOneOf: [['noon', '2 pm']]), ['Says none of "noon", "2 pm".']],
    'says one thing but not the other' => fn () => [new AiTestTurn('When?', saysOneOf: [['3 pm'], ['lobby']]), ['Does not say "lobby".']],
    'never says, not said' => fn () => [new AiTestTurn('When?', neverSays: ['noon']), []],
    'never says, said in another case' => fn () => [new AiTestTurn('When?', neverSays: ['3 pm']), ['Says "3 pm", which it must not.']],
]);

it('asks the judge with the rule and the whole chat', function () {
    TestReplyJudge::fake([['pass' => false, 'reason' => 'It gives no date.']])->preventStrayPrompts();

    $result = checkTestReply(new AiTestTurn('When?', judgeRule: 'Gives a date.'));

    expect($result->passed())->toBeFalse()
        ->and($result->failures())->toBe(['Not a good reply: It gives no date.'])
        ->and($result->verdict)->toMatchArray(['pass' => false, 'reason' => 'It gives no date.']);
    TestReplyJudge::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('Gives a date.')
        && $prompt->contains('Hello from the hotel.')
        && $prompt->contains('[Assistant called: '.AiTool::CheckRoomsAndPrices->value.']')
        && $prompt->contains('2026-10-14'));
});

it('gives the judge the day at the property, not the UTC day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-14 20:00', 'UTC'));
    TestReplyJudge::fake([['pass' => true, 'reason' => 'Fine.']])->preventStrayPrompts();

    checkTestReply(new AiTestTurn('When?', judgeRule: 'Gives a date.'));

    TestReplyJudge::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains("# Today\n\n2026-10-15"));
});

it('passes when the judge says yes', function () {
    TestReplyJudge::fake([['pass' => true, 'reason' => 'It gives the time.']])->preventStrayPrompts();

    expect(checkTestReply(new AiTestTurn('When?', judgeRule: 'Gives the time.'))->passed())->toBeTrue();
});

it('retries a failed case and passes it on 2 of 3', function (array $runs, int $runsPassed, int $runsTotal, bool $passed) {
    $score = app(AiTestChecks::class)->score(function () use (&$runs): bool {
        return array_shift($runs) ?? throw new LogicException('One run too many.');
    });

    expect([$score->runsPassed, $score->runsTotal, $score->passed()])->toBe([$runsPassed, $runsTotal, $passed]);
})->with([
    'passes first time' => [[true], 1, 1, true],
    'fails, then passes twice' => [[false, true, true], 2, 3, true],
    'fails, passes, fails' => [[false, true, false], 1, 3, false],
    'fails twice' => [[false, false], 0, 2, false],
]);
