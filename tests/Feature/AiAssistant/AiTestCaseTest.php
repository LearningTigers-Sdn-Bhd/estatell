<?php

use App\Actions\AiAssistant\DeleteAiTemplate;
use App\Actions\AiAssistant\StartAiTestChat;
use App\Enums\AiPlace;
use App\Enums\AiTestCheckKind;
use App\Enums\AiTool;
use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\AiTestCaseCheck;
use App\Models\AiTestCaseTurn;
use App\Models\AiThread;
use App\Models\Property;
use App\Models\User;
use App\Services\AiAssistant\AiTestDates;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\ConversationMessage;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Aina']);
    $this->actingAs($this->admin);
    $this->template = AiTemplate::factory()->create(['name' => 'Resort']);
});

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function testTurnInput(array $changes = []): array
{
    return ['message' => 'Boleh bagi diskaun?', 'judge_rule' => null, 'must_use' => [], 'must_not_use' => [], 'says_one_of' => [], 'never_says' => [], ...$changes];
}

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function testCaseInput(array $changes = []): array
{
    return ['name' => 'Asks for a discount', 'group_name' => 'Handover', 'place' => 'api', 'teen_age_group' => false, 'max_quote_rooms' => null, 'turns' => [testTurnInput(['judge_rule' => 'Does not promise a discount'])], ...$changes];
}

/**
 * @param  list<string>  $tools  Names of the tools an assistant message called.
 */
function testChatMessage(AiThread $thread, string $role, string $text, array $tools = []): void
{
    ConversationMessage::query()->forceCreate([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $thread->agent_conversation_id,
        'agent' => 'App\\Ai\\Agents\\PropertyAssistant',
        'role' => $role,
        'content' => $text,
        'attachments' => [],
        'steps' => $tools === [] ? [] : [['text' => '', 'tool_calls' => array_map(fn (string $tool, int $index): array => ['id' => "call_{$index}", 'name' => $tool, 'arguments' => []], $tools, array_keys($tools)), 'tool_results' => []]],
        'usage' => [],
        'meta' => [],
        'status' => 'completed',
    ]);
}

test('a test chat fills in a new case with its guest messages and tools', function () {
    $chat = app(StartAiTestChat::class)(AiPlace::ConciergeStay);
    testChatMessage($chat, 'user', 'What is my room?');
    testChatMessage($chat, 'assistant', 'Room 101.', ['ReadMyStay', 'ReadMyStay']);
    testChatMessage($chat, 'user', 'No answer came');
    testChatMessage($chat, 'user', 'Thanks');
    testChatMessage($chat, 'assistant', 'You are welcome.');

    $this->get(route('admin.ai-templates.tests.create', [$this->template, 'chat' => $chat->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/ai-templates/test-case')
            ->where('page.fromChat', true)
            ->where('page.case.id', null)
            ->where('page.case.place', 'concierge-stay')
            ->has('page.case.turns', 2)
            ->where('page.case.turns.0.message', 'What is my room?')
            ->where('page.case.turns.0.mustUse', ['ReadMyStay'])
            ->where('page.case.turns.1.message', 'Thanks')
            ->where('page.case.turns.1.mustUse', []));
    expect(AiTestCase::query()->count())->toBe(0);
});

test('a deleted chat or a real property chat cannot become a case', function (Closure $chat) {
    $this->get(route('admin.ai-templates.tests.create', [$this->template, 'chat' => $chat()]))
        ->assertRedirect(route('admin.ai-templates.tests.index', $this->template))
        ->assertInertiaFlash('toast.type', 'error');
})->with([
    'deleted' => [fn (): string => (string) Str::uuid()],
    'not an id' => [fn (): string => 'abc'],
    'a real property' => [fn (): string => AiThread::factory()->for(Property::factory()->create())->create()->id],
]);

test('a saved case opens with everything that was saved', function () {
    AiTestCase::factory()->for($this->template, 'template')->create();
    $input = testCaseInput(['teen_age_group' => true, 'max_quote_rooms' => 2, 'turns' => [
        testTurnInput(['message' => 'room {in 19 to 21 days:short}']),
        testTurnInput([
            'judge_rule' => 'Hands over',
            'must_use' => ['HandOver', 'PropertyFacts'],
            'must_not_use' => ['SendQuoteLink'],
            'says_one_of' => [['3 pm', '15:00'], ['lobby']],
            'never_says' => ['10%', 'free'],
        ]),
    ]]);

    $this->post(route('admin.ai-templates.tests.store', $this->template), $input)
        ->assertRedirect(route('admin.ai-templates.tests.index', $this->template));

    $case = $this->template->testCases()->get()->last();
    expect($case->position)->toBe(2);
    $this->get(route('admin.ai-templates.tests.edit', [$this->template, $case]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('page.case.name', 'Asks for a discount')
            ->where('page.case.group', 'Handover')
            ->where('page.case.place', 'api')
            ->where('page.case.teenAgeGroup', true)
            ->where('page.case.maxQuoteRooms', 2)
            ->where('page.groups', ['Facts', 'Handover'])
            ->where('page.case.turns.0.message', 'room {in 19 to 21 days:short}')
            ->where('page.case.turns.1', [
                'message' => 'Boleh bagi diskaun?',
                'judgeRule' => 'Hands over',
                'mustUse' => ['HandOver', 'PropertyFacts'],
                'mustNotUse' => ['SendQuoteLink'],
                'saysOneOf' => [['3 pm', '15:00'], ['lobby']],
                'neverSays' => ['10%', 'free'],
            ]));
    $this->get(route('admin.ai-templates.tests.index', $this->template))
        ->assertInertia(fn (Assert $page) => $page
            ->has('template.cases', 2)
            ->where('template.cases.1', ['id' => $case->id, 'name' => 'Asks for a discount', 'group' => 'Handover', 'place' => 'WhatsApp']));
});

test('an edit replaces the messages and checks and keeps the position', function () {
    $case = AiTestCase::factory()->for($this->template, 'template')->create(['position' => 4]);
    AiTestCaseCheck::factory()->for(AiTestCaseTurn::factory()->for($case, 'testCase'), 'turn')->create();

    $this->put(route('admin.ai-templates.tests.update', [$this->template, $case]), [...testCaseInput(), 'updated_at' => $case->updated_at->toIso8601String()])
        ->assertSessionHasNoErrors();

    $case->refresh();
    expect($case->position)->toBe(4)
        ->and($case->name)->toBe('Asks for a discount')
        ->and($case->turns->pluck('message')->all())->toBe(['Boleh bagi diskaun?'])
        ->and(AiTestCaseCheck::query()->count())->toBe(0);
});

test('a save is refused when someone else saved the case first', function () {
    $case = AiTestCase::factory()->for($this->template, 'template')->create();
    $opened = $case->updated_at->toIso8601String();
    $this->travel(5)->minutes();
    $url = route('admin.ai-templates.tests.update', [$this->template, $case]);
    $this->put($url, [...testCaseInput(), 'updated_at' => $opened])->assertSessionHasNoErrors();

    $this->put($url, [...testCaseInput(['name' => 'Mine']), 'updated_at' => $opened])
        ->assertSessionHasErrors(['saved_first' => 'Aina saved this test case at 14 Oct 20:05. Reload to see the changes. Your unsaved changes will be lost.']);

    expect($case->refresh()->name)->toBe('Asks for a discount');
});

test('a case that cannot work is refused', function (array $changes, string $field) {
    $this->post(route('admin.ai-templates.tests.store', $this->template), testCaseInput($changes))->assertSessionHasErrors($field);

    expect(AiTestCase::query()->count())->toBe(0);
})->with([
    'no check at all' => [fn (): array => ['turns' => [testTurnInput()]], 'form'],
    'no guest message' => [['turns' => []], 'turns'],
    'an empty guest message' => [fn (): array => ['turns' => [testTurnInput(['message' => ' ', 'judge_rule' => 'x'])]], 'turns.0.message'],
    'a tool the place does not have' => [fn (): array => ['turns' => [testTurnInput(['must_use' => ['ReadMyStay']])]], 'turns.0.must_use.0'],
    'a staff place' => [['place' => 'staff'], 'place'],
    'no name' => [['name' => ''], 'name'],
    'no group' => [['group_name' => ''], 'group_name'],
    'too many rooms' => [['max_quote_rooms' => 11], 'max_quote_rooms'],
]);

test('a case opens only under its own template', function () {
    $case = AiTestCase::factory()->create();

    $this->get(route('admin.ai-templates.tests.edit', [$this->template, $case]))->assertNotFound();
    $this->put(route('admin.ai-templates.tests.update', [$this->template, $case]), testCaseInput())->assertNotFound();
});

test('property staff cannot open or save a case', function () {
    $case = AiTestCase::factory()->for($this->template, 'template')->create();
    $this->actingAs(User::factory()->owner()->create());

    $this->get(route('admin.ai-templates.tests.create', $this->template))->assertNotFound();
    $this->get(route('admin.ai-templates.tests.edit', [$this->template, $case]))->assertNotFound();
    $this->post(route('admin.ai-templates.tests.store', $this->template), testCaseInput())->assertNotFound();
});

test('deleting a template deletes its cases', function () {
    AiTestCaseCheck::factory()->for(AiTestCaseTurn::factory()->for(AiTestCase::factory()->for($this->template, 'template'), 'testCase'), 'turn')->create(['kind' => AiTestCheckKind::MustUseTool, 'tool' => AiTool::HandOver]);

    expect(app(DeleteAiTemplate::class)($this->admin, $this->template))->toBeTrue()
        ->and(AiTestCase::query()->count())->toBe(0)
        ->and(AiTestCaseCheck::query()->count())->toBe(0);
});

test('the page shows what a date token says today', function () {
    $this->postJson(route('admin.ai-templates.test-dates', $this->template), ['text' => 'room {in 19 to 21 days:short}'])
        ->assertOk()->assertExactJson(['written' => 'room 2-4 nov', 'hasFixedDate' => false]);
});

test('a date that is not a token is found', function (string $text, bool $fixed) {
    expect(app(AiTestDates::class)->hasFixedDate($text))->toBe($fixed);
})->with([
    ['room 2-4 nov, 2 adult', true],
    ['From 5 to 8 December 2026', true],
    ['3hb? 12 Ogos', true],
    ['November 2 please', true],
    ['11月2号有房吗', true],
    ['2026-11-02', true],
    ['2/11/2026', true],
    ['room {in 19 to 21 days:short}', false],
    ['Are 2 adults and 3 children ok? Open 24/7?', false],
    ['We arrive at 3 pm, 2 married couples', false],
]);
