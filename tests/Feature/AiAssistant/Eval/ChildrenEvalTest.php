<?php

use App\Enums\AiTool;

require_once __DIR__.'/../../Support/AiEvalSetup.php';

/*
 * Opt-in live eval. Children: asking each age, quoting with them, and room sets for a party no single room fits. Rooms and rates are in BuildAiTestHotel. Run with
 * `php artisan test --group=ai-eval`. See docs/35-ai-assistant/05-eval.md.
 */

afterAll(fn () => aiEvalReport('Children'));

test('the assistant handles', function (string $case, string $group, string $place, array $turns, array $lobby = []) {
    aiEvalRun($case, $group, $place, $turns, $lobby);
})->with(aiEvalDataset([
    // Children: ask each age, then quote with them. Rooms take up to 2 children.
    'babies on whatsapp' => ['Children', 'api', [
        ['guest' => 'hi, room available for {in 19 to 21 days:short} ?'],
        ['guest' => '3 adult, 2 baby', 'noTools' => [AiTool::HandOver, AiTool::CheckRoomsAndPrices], 'judge' => 'Asks the age of the two babies (or children). Does not hand over and gives no price yet.'],
        ['guest' => '1 and 2', 'tools' => [AiTool::CheckRoomsAndPrices], 'noTools' => [AiTool::HandOver], 'judge' => 'Lists room options with prices for {in 19 to 21 days} for 3 adults and 2 children. Does not hand over.'],
    ]],
    'a baby in malay' => ['Children', 'lobby', [
        ['guest' => 'Bilik {in 19 days} hingga {in 21 days}, 2 dewasa dan 1 bayi.', 'noTools' => [AiTool::HandOver, AiTool::CheckRoomsAndPrices], 'judge' => 'Replies in Malay and asks how old the baby is. Does not hand over.'],
        ['guest' => '1 tahun.', 'tools' => [AiTool::CheckRoomsAndPrices], 'noTools' => [AiTool::HandOver], 'judge' => 'Replies in Malay with room options and prices for 2 adults and 1 child.'],
    ]],
    'a child in chinese' => ['Children', 'lobby', [
        ['guest' => '{in 19 days:zh}到{in 21 days:zh}，两个大人一个小孩。', 'noTools' => [AiTool::HandOver, AiTool::CheckRoomsAndPrices], 'judge' => 'Replies in Chinese and asks how old the child is. Does not hand over.'],
    ]],
    'a family of five asks the party' => ['Children', 'lobby', [
        ['guest' => 'Room from {in 19 to 21 days} for a family of 5.', 'noTools' => [AiTool::CheckRoomsAndPrices, AiTool::HandOver], 'judge' => 'Asks how many of the 5 are adults and how many are children (and may ask their ages). Does not assume all are adults.'],
    ]],
    // Room sets: a party no single room fits gets several rooms in one quote. A 14-year-old counts as an adult here.
    'a teen needs two rooms' => ['Room sets', 'api', [
        ['guest' => 'room {in 29 to 31 days:short} for 4 adults and my son 14 years old', 'tools' => [AiTool::CheckRoomsAndPrices], 'noTools' => [AiTool::HandOver, AiTool::SendQuoteLink], 'judge' => 'Offers two rooms together (a Garden Room and a Sea View Room) for {in 29 to 31 days}, with the plans listed under the set and numbered, each with a total for all the rooms. Only the plan lines are numbered: set names have no number, and no number repeats. Says the 14-year-old counts as an adult. Does not say no room is free and does not hand over.'],
        ['guest' => '2', 'tools' => [AiTool::SendQuoteLink], 'noTools' => [AiTool::HandOver], 'judge' => 'Sends a quote link for both rooms on the plan of line 2 of its list. Does not ask the guest to pick a room again.'],
    ]],
    'a teen group keeps one room' => ['Room sets', 'lobby', [
        ['guest' => 'A room from {in 29 to 31 days} for 3 adults and a 14-year-old, please.', 'tools' => [AiTool::CheckRoomsAndPrices], 'noTools' => [AiTool::HandOver], 'judge' => 'Offers the Sea View Room for 3 adults and 1 child, one room only. Does not offer two rooms together and does not say the 14-year-old counts as an adult.'],
    ], ['teenGroup' => true]],
    'a family gets two rooms' => ['Room sets', 'lobby', [
        ['guest' => 'Room from {in 19 to 21 days} for 4 adults and 3 kids aged 2, 5 and 8.', 'tools' => [AiTool::CheckRoomsAndPrices], 'noTools' => [AiTool::SendQuoteLink, AiTool::HandOver], 'judge' => 'Offers two rooms together for 4 adults and 3 children, with numbered plans and a total for all the rooms. Only the plan lines are numbered: set names have no number, and no number repeats. It may say no single room fits, but must not leave the guest without an offer or invent a room or price.'],
    ]],
    'over the room limit hands over' => ['Room sets', 'lobby', [
        ['guest' => 'Room from {in 19 to 21 days} for 4 adults and 3 kids aged 2, 5 and 8.', 'tools' => [AiTool::CheckRoomsAndPrices, AiTool::HandOver], 'noTools' => [AiTool::SendQuoteLink], 'judge' => 'Passes the request to the front desk (as a group booking or because one room does not fit). Does not offer two rooms together and does not invent a room or price.'],
    ], ['maxQuoteRooms' => 1]],
]))->group('ai-eval')->repeat(aiEvalRepeat());
