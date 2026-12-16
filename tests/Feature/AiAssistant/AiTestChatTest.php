<?php

use App\Actions\AiAssistant\BuildAiTestHotel;
use App\Ai\Agents\GuestReplyCheck;
use App\Ai\Agents\PropertyAssistant;
use App\Enums\AiPlace;
use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleLine;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\AiThread;
use App\Models\AiTurn;
use App\Models\GuestRequest;
use App\Models\Property;
use App\Models\Scopes\HideTestHotel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Prompts\AgentPrompt;

require_once __DIR__.'/../Support/AiRuleSetup.php';

beforeEach(function () {
    config(['ai.eval_key' => 'sk-eval-1234']);
    GuestReplyCheck::fake(fn (): array => ['guest_only' => true, 'reply' => '']);
    $this->actingAs(User::factory()->admin()->create());
});

/** A template whose live version says "Live rule." and, with `$draft`, whose draft says "Draft rule.". */
function testChatTemplate(bool $draft = true): AiTemplate
{
    $template = AiTemplate::factory()->create(['name' => 'Resort']);
    addAlwaysAiRule(AiRuleVersion::factory()->forTemplate($template)->published()->create(), 'Live rule.', 1);

    if ($draft) {
        addAlwaysAiRule(AiRuleVersion::factory()->forTemplate($template)->draft()->create(), 'Draft rule.', 1);
    }

    return $template;
}

/**
 * @param  array<string, mixed>  $body
 */
function sendTestMessage(AiTemplate $template, array $body = []): TestResponse
{
    return test()->postJson(route('admin.ai-templates.test-chat.send', $template), ['place' => AiPlace::ConciergeLobby->value, 'text' => 'Hi', ...$body]);
}

function testPrompt(AgentPrompt $prompt): string
{
    return (string) $prompt->agent->instructions();
}

test('the tab shows what the tests use', function () {
    $template = testChatTemplate();
    addAiRuleBlock(AiRule::factory()->for($template->versions()->draft()->first(), 'version')->forQuestion('asks about weddings')->create(['position' => 2]), AiRuleBlockKind::Step, 'hand over');

    $this->get(route('admin.ai-templates.tests.index', $template))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ai-templates/tests')
            ->where('template.liveNumber', 1)
            ->where('template.testsDraft', true)
            ->where('template.hasKey', true)
            ->where('template.example', 'Any room from 2 to 4 November 2026 for 2 adults?')
            ->where('template.leftOutRules', ['When the guest asks about weddings'])
            ->where('template.places', [
                ['value' => 'concierge-lobby', 'label' => 'Lobby'],
                ['value' => 'concierge-stay', 'label' => 'Stay'],
                ['value' => 'api', 'label' => 'WhatsApp'],
            ]));
});

test('a message is answered with the draft rules in each place', function (AiPlace $place) {
    PropertyAssistant::fake(['Hello.'])->preventStrayPrompts();

    $response = sendTestMessage(testChatTemplate(), ['place' => $place->value])->assertOk()->assertJson(['reply' => 'Hello.', 'tools' => []]);

    PropertyAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains(testPrompt($prompt), '- Draft rule.')
        && ! str_contains(testPrompt($prompt), 'Live rule.')
        && str_contains(testPrompt($prompt), 'Teluk Biru Resort'));
    $thread = AiThread::query()->findOrFail($response->json('chat'));
    expect($thread->place)->toBe($place)
        ->and($thread->reservation_unit_id !== null)->toBe($place === AiPlace::ConciergeStay)
        ->and(AiRuleLine::query()->count())->toBe(0);
})->with([AiPlace::ConciergeLobby, AiPlace::ConciergeStay, AiPlace::Api]);

test('the live rules are used when there is no draft', function () {
    PropertyAssistant::fake(['Hello.'])->preventStrayPrompts();

    sendTestMessage(testChatTemplate(draft: false))->assertOk();

    PropertyAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains(testPrompt($prompt), '- Live rule.'));
});

test('a rule that calls a tool the place lacks is left out', function () {
    PropertyAssistant::fake(['Hello.', 'Hello.'])->preventStrayPrompts();
    $template = testChatTemplate();
    $bill = AiRule::factory()->for($template->versions()->draft()->first(), 'version')->forQuestion('asks about their bill')->create(['position' => 2]);
    startAiRuleAt(addAiToolBlock($bill, AiTool::ReadMyStay));

    sendTestMessage($template, ['text' => 'In the lobby']);
    sendTestMessage($template, ['text' => 'On the stay page', 'place' => AiPlace::ConciergeStay->value]);

    PropertyAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'In the lobby' && ! str_contains(testPrompt($prompt), 'asks about their bill'));
    PropertyAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'On the stay page' && str_contains(testPrompt($prompt), 'asks about their bill'));
});

test('a second message continues the chat and a new chat never shares it', function () {
    PropertyAssistant::fake(['One.', 'Two.', 'Three.'])->preventStrayPrompts();
    $template = testChatTemplate();
    $stay = ['place' => AiPlace::ConciergeStay->value];

    $first = sendTestMessage($template, $stay)->json('chat');
    $again = sendTestMessage($template, [...$stay, 'chat' => $first])->assertOk()->json('chat');
    $other = sendTestMessage($template, $stay)->json('chat');

    expect($again)->toBe($first)
        ->and($other)->not->toBe($first)
        ->and(AiTurn::query()->where('ai_thread_id', $first)->count())->toBe(2)
        ->and(AiTurn::query()->where('ai_thread_id', $other)->count())->toBe(1);
});

test('clear deletes the chat with its messages and log', function () {
    PropertyAssistant::fake(['One.'])->preventStrayPrompts();
    $template = testChatTemplate();
    $chat = sendTestMessage($template)->json('chat');

    $this->deleteJson(route('admin.ai-templates.test-chat.clear', [$template, $chat]))->assertOk()->assertJson(['deleted' => true]);

    expect(AiThread::query()->count())->toBe(0)
        ->and(AiTurn::query()->count())->toBe(0)
        ->and(DB::table('agent_conversations')->count())->toBe(0)
        ->and(DB::table('agent_conversation_messages')->count())->toBe(0);
});

test('a real property chat cannot be answered or deleted', function () {
    PropertyAssistant::fake()->preventStrayPrompts();
    $template = testChatTemplate();
    $thread = AiThread::factory()->for(Property::factory()->create())->create();

    sendTestMessage($template, ['chat' => $thread->id])->assertConflict();
    $this->deleteJson(route('admin.ai-templates.test-chat.clear', [$template, $thread->id]))->assertJson(['deleted' => false]);

    expect(AiThread::query()->whereKey($thread->id)->exists())->toBeTrue();
    PropertyAssistant::assertNeverPrompted();
});

test('a new chat deletes the chats left for a day and keeps the newer ones', function () {
    PropertyAssistant::fake(['One.', 'Two.', 'Three.'])->preventStrayPrompts();
    $template = testChatTemplate();
    $real = AiThread::factory()->for(Property::factory()->create())->create(['last_message_at' => now()->subDays(5)]);
    $old = sendTestMessage($template)->json('chat');
    $this->travel(2)->hours();
    $recent = sendTestMessage($template)->json('chat');
    $this->travel(22)->hours();
    $new = sendTestMessage($template)->json('chat');

    expect(AiThread::query()->pluck('id')->all())->toEqualCanonicalizing([$real->id, $recent, $new])
        ->not->toContain($old);
});

test('a rebuilt test hotel has no guest requests from earlier chats', function () {
    $hotel = app(BuildAiTestHotel::class)(today());
    $other = GuestRequest::factory()->create();
    GuestRequest::factory()->create(['property_id' => $hotel->property->id, 'reservation_unit_id' => $hotel->stay->id]);

    app(BuildAiTestHotel::class)(today());

    expect(GuestRequest::query()->pluck('id')->all())->toBe([$other->id]);
});

test('the chat says so when the AI cannot answer', function (AiPlace $place) {
    PropertyAssistant::fake([fn () => throw ProviderOverloadedException::forProvider('openai')]);

    sendTestMessage(testChatTemplate(), ['place' => $place->value])
        ->assertServiceUnavailable()
        ->assertJson(['message' => 'The AI could not answer. Try again in a moment.']);

    expect(HideTestHotel::isRevealed())->toBeFalse();
})->with([AiPlace::ConciergeLobby, AiPlace::Api]);

test('without the eval key nothing is sent', function () {
    config(['ai.eval_key' => null]);
    PropertyAssistant::fake()->preventStrayPrompts();
    $template = testChatTemplate();

    sendTestMessage($template)->assertConflict()->assertJson(['message' => 'Set AI_EVAL_OPENAI_KEY on the server to run tests.']);
    $this->get(route('admin.ai-templates.tests.index', $template))->assertInertia(fn (Assert $page) => $page->where('template.hasKey', false));

    PropertyAssistant::assertNeverPrompted();
});

test('a message needs a template place and text', function (array $body, string $field) {
    sendTestMessage(testChatTemplate(), $body)->assertJsonValidationErrorFor($field);
})->with([
    'a staff place' => [['place' => AiPlace::Staff->value], 'place'],
    'no text' => [['text' => ''], 'text'],
    'long text' => [['text' => str_repeat('a', 2001)], 'text'],
]);

test('property staff cannot open the tab or chat', function () {
    $template = testChatTemplate();
    $this->actingAs(User::factory()->owner()->create());

    $this->get(route('admin.ai-templates.tests.index', $template))->assertNotFound();
    sendTestMessage($template)->assertNotFound();
});
