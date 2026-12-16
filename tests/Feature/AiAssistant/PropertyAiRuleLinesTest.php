<?php

use App\Enums\AiPlace;
use App\Enums\AiScope;
use App\Enums\AiTool;
use App\Models\AiRuleLine;
use App\Models\AiThread;
use App\Models\PropertyAiScope;
use App\Services\AiAssistant\AssistantInstructions;
use App\Services\AiAssistant\PropertyAiRuleLines;

require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';
require_once __DIR__.'/../Support/AiRuleSetup.php';

test('a property gets its own lines in order', function () {
    $property = conciergeQuoteSetup()['property'];
    AiRuleLine::factory()->for($property)->create(['position' => 2, 'text' => 'Mention the sunset deck.']);
    AiRuleLine::factory()->for($property)->create(['position' => 1, 'text' => 'Keep replies short.']);

    expect(app(PropertyAiRuleLines::class)->forProperty($property, AiTool::cases()))->toBe(['Keep replies short.', 'Mention the sunset deck.']);
});

test('a property with no lines gets the Default template\'s live rules', function () {
    $property = conciergeQuoteSetup()['property'];

    $lines = app(PropertyAiRuleLines::class)->forProperty($property, AiTool::cases());

    expect($lines)->toHaveCount(13)
        ->and($lines[0])->toBe('Answer only about this property and the guest\'s stay. Politely decline anything else.');
});

test('a chat never starts without rules', function () {
    $property = conciergeQuoteSetup()['property'];
    removeDefaultAiTemplate();

    app(PropertyAiRuleLines::class)->forProperty($property, AiTool::cases());
})->throws(LogicException::class, 'The Default AI template has no published version.');

test('the instructions open with the property\'s own rule lines', function () {
    $property = conciergeQuoteSetup()['property'];
    AiRuleLine::factory()->for($property)->create(['position' => 1, 'text' => 'Mention the sunset deck.']);
    $thread = AiThread::factory()->for($property)->create();

    expect(app(AssistantInstructions::class)->for($thread))
        ->toStartWith("You are the assistant of {$property->name}, a place to stay. You help guests with questions about this property only.\n\n# Rules\n\n- Mention the sunset deck.\n\n");
});

test('a line that calls a tool the chat does not have is left out', function () {
    $property = conciergeQuoteSetup()['property'];
    AiRuleLine::factory()->for($property)->create(['position' => 1, 'text' => 'Keep replies short.']);
    $quote = AiRuleLine::factory()->for($property)->create(['position' => 2, 'text' => 'When the guest asks for a room: call CheckRoomsAndPrices.']);
    $quote->tools()->create(['tool' => AiTool::CheckRoomsAndPrices]);
    $stay = AiRuleLine::factory()->for($property)->create(['position' => 3, 'text' => 'When the guest asks about their bill: call ReadMyStay.']);
    $stay->tools()->create(['tool' => AiTool::ReadMyStay]);

    expect(app(PropertyAiRuleLines::class)->forProperty($property, [AiTool::PropertyFacts, AiTool::CheckRoomsAndPrices, AiTool::HandOver]))
        ->toBe(['Keep replies short.', 'When the guest asks for a room: call CheckRoomsAndPrices.']);
});

test('the instructions leave out a rule whose tool is off for the chat', function () {
    $property = conciergeQuoteSetup()['property'];
    $quote = AiRuleLine::factory()->for($property)->create(['position' => 1, 'text' => 'When the guest asks for a room: call CheckRoomsAndPrices.']);
    $quote->tools()->create(['tool' => AiTool::CheckRoomsAndPrices]);
    $thread = AiThread::factory()->for($property)->create(['place' => AiPlace::ConciergeLobby]);

    expect(app(AssistantInstructions::class)->for($thread))->toContain('call CheckRoomsAndPrices');

    PropertyAiScope::query()->where('property_id', $property->id)->where('scope', AiScope::RoomQuotes)->update(['enabled' => false]);

    expect(app(AssistantInstructions::class)->for($thread))->not->toContain('call CheckRoomsAndPrices');
});
