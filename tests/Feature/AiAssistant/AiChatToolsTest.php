<?php

use App\Ai\Agents\PropertyAssistant;
use App\Enums\AiPlace;
use App\Enums\AiScope;
use App\Enums\AiTool;
use App\Models\AiThread;
use App\Models\PropertyAiScope;
use App\Services\AiAssistant\AiChatTools;

require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';

test('a chat has its place tools without those whose scope is off, and the agent gets the same tools', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create(['place' => AiPlace::ConciergeLobby]);
    $agentTools = fn (): array => collect(PropertyAssistant::make(thread: $thread)->tools())->map(fn (object $tool): string => class_basename($tool))->all();
    $chatTools = fn (): array => array_map(fn (AiTool $tool): string => $tool->value, app(AiChatTools::class)->for($thread));

    expect($chatTools())->toBe(['PropertyFacts', 'CheckRoomsAndPrices', 'SendQuoteLink', 'HandOver'])
        ->and($agentTools())->toBe($chatTools());

    PropertyAiScope::query()->where('property_id', $setup['property']->id)->where('scope', AiScope::RoomQuotes)->update(['enabled' => false]);

    expect($chatTools())->toBe(['PropertyFacts', 'HandOver'])
        ->and($agentTools())->toBe($chatTools());
});
