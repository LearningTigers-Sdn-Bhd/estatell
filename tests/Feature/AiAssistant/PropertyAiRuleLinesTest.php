<?php

use App\Models\AiRuleLine;
use App\Models\AiThread;
use App\Services\AiAssistant\AssistantInstructions;
use App\Services\AiAssistant\PropertyAiRuleLines;

require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';

test('a property gets its own lines in order', function () {
    $property = conciergeQuoteSetup()['property'];
    AiRuleLine::factory()->for($property)->create(['position' => 2, 'text' => 'Mention the sunset deck.']);
    AiRuleLine::factory()->for($property)->create(['position' => 1, 'text' => 'Keep replies short.']);

    expect(app(PropertyAiRuleLines::class)->forProperty($property))->toBe(['Keep replies short.', 'Mention the sunset deck.']);
});

test('a property with no lines gets the Default template\'s live rules', function () {
    $property = conciergeQuoteSetup()['property'];

    $lines = app(PropertyAiRuleLines::class)->forProperty($property);

    expect($lines)->toHaveCount(13)
        ->and($lines[0])->toBe('Answer only about this property and the guest\'s stay. Politely decline anything else.');
});

test('the instructions open with the property\'s own rule lines', function () {
    $property = conciergeQuoteSetup()['property'];
    AiRuleLine::factory()->for($property)->create(['position' => 1, 'text' => 'Mention the sunset deck.']);
    $thread = AiThread::factory()->for($property)->create();

    expect(app(AssistantInstructions::class)->for($thread))
        ->toStartWith("You are the assistant of {$property->name}, a place to stay. You help guests with questions about this property only.\n\n# Rules\n\n- Mention the sunset deck.\n\n");
});
