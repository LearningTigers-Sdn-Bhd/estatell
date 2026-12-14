<?php

use App\Actions\AiAssistant\RecordAiTurn;
use App\Ai\Agents\PropertyAssistant;
use App\Ai\Tools\CheckRoomsAndPrices;
use App\Ai\Tools\HandOver;
use App\Ai\Tools\PropertyFacts;
use App\Ai\Tools\SendQuoteLink;
use App\Enums\AiOutcome;
use App\Enums\AiPlace;
use App\Enums\AiScope;
use App\Models\AiThread;
use App\Models\AiTurn;
use App\Models\Amenity;
use App\Models\ConciergeQuote;
use App\Models\PropertyAgeGroup;
use App\Models\PropertyAiScope;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Services\AiAssistant\AssistantInstructions;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Tools\Request as ToolRequest;

require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';

/**
 * @return array<string, mixed>
 */
function quoteToolInput(array $with = []): array
{
    return ['arrival_date' => '2026-11-02', 'departure_date' => '2026-11-04', 'adults' => 2, ...$with];
}

test('the lobby agent gets the quote tools only while RoomQuotes is on', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create(['place' => AiPlace::ConciergeLobby]);
    $tools = fn (): array => collect(PropertyAssistant::make(thread: $thread)->tools())->map(fn (object $tool): string => $tool::class)->all();

    expect($tools())->toBe([PropertyFacts::class, CheckRoomsAndPrices::class, SendQuoteLink::class, HandOver::class]);

    PropertyAiScope::query()->where('property_id', $setup['property']->id)->where('scope', AiScope::RoomQuotes)->update(['enabled' => false]);
    expect($tools())->toBe([PropertyFacts::class, HandOver::class]);
});

test('the knowledge describes the room types sold online, and only those', function () {
    ['property' => $property, 'type' => $type] = conciergeQuoteSetup();
    $type->forceFill(['description' => 'Queen bed and a balcony over the bay.', 'smoking_allowed' => false])->save();
    $type->amenities()->attach(Amenity::factory()->create(['name' => 'Air conditioning'])->id);
    RoomType::factory()->for($property)->create(['name' => 'Staff Quarters', 'description' => 'Not for guests.']);

    $rooms = app(AssistantInstructions::class)->knowledge($property)['rooms'];

    expect($rooms)->toHaveCount(1)
        ->and($rooms[0])->toMatchArray(['name' => $type->name, 'description' => 'Queen bed and a balcony over the bay.', 'max_adults' => 4, 'max_children' => 2, 'smoking_allowed' => false, 'amenities' => ['Air conditioning']]);
});

test('CheckRoomsAndPrices lists each plan sold online with its stay total', function () {
    $setup = conciergeQuoteSetup();
    $tool = app(CheckRoomsAndPrices::class, ['property' => $setup['property']]);

    $result = json_decode((string) $tool->handle(new ToolRequest(quoteToolInput())), true);

    expect($result['nights'])->toBe(2)
        ->and($result['rooms'])->toBe([
            ['room_type_id' => $setup['type']->id, 'rate_plan_id' => $setup['roomOnly']->id, 'room' => 'Deluxe Double', 'plan' => 'Room only', 'total' => '200.00', 'currency' => 'MYR', 'current_choice' => false],
            ['room_type_id' => $setup['type']->id, 'rate_plan_id' => $setup['breakfast']->id, 'room' => 'Deluxe Double', 'plan' => 'With breakfast', 'total' => '260.00', 'currency' => 'MYR', 'current_choice' => false],
        ]);
});

test('CheckRoomsAndPrices puts the plan of the chat\'s open link first as the current choice', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create();
    savedConciergeQuote($setup, $setup['breakfast'], ['ai_turn_id' => AiTurn::factory()->create(['ai_thread_id' => $thread->id])->id]);
    $tool = app(CheckRoomsAndPrices::class, ['property' => $setup['property'], 'thread' => $thread]);

    $result = json_decode((string) $tool->handle(new ToolRequest(quoteToolInput())), true);

    expect(array_column($result['rooms'], 'plan'))->toBe(['With breakfast', 'Room only'])
        ->and(array_column($result['rooms'], 'current_choice'))->toBe([true, false])
        ->and($result['current_choice_unavailable'])->toBeNull();
});

test('CheckRoomsAndPrices names the current choice when that plan is not free', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create();
    savedConciergeQuote($setup, $setup['staff'], ['ai_turn_id' => AiTurn::factory()->create(['ai_thread_id' => $thread->id])->id]);
    $tool = app(CheckRoomsAndPrices::class, ['property' => $setup['property'], 'thread' => $thread]);

    $result = json_decode((string) $tool->handle(new ToolRequest(quoteToolInput())), true);

    expect(array_column($result['rooms'], 'current_choice'))->toBe([false, false])
        ->and($result['current_choice_unavailable'])->toBe('Deluxe Double, Staff rate');
});

test('a quote saves its room 1 with the children\'s ages, counts an older child as an adult and books them', function () {
    $setup = conciergeQuoteSetup();
    PropertyAgeGroup::factory()->for($setup['property'])->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    PropertyAgeGroup::factory()->for($setup['property'])->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 11]);
    $input = quoteToolInput(['adults' => 1, 'child_ages' => [1, 14]]);

    $checked = json_decode((string) app(CheckRoomsAndPrices::class, ['property' => $setup['property']])->handle(new ToolRequest($input)), true);
    $sent = json_decode((string) app(SendQuoteLink::class, ['property' => $setup['property']])
        ->handle(new ToolRequest([...$input, 'room_type_id' => $setup['type']->id, 'rate_plan_id' => $setup['roomOnly']->id])), true);
    $quote = ConciergeQuote::query()->with('rooms.children')->sole();
    $room = $quote->rooms->sole();

    expect($checked['adults'])->toBe(2)
        ->and($checked['child_ages'])->toBe([1])
        ->and($sent['child_ages'])->toBe([1])
        ->and($room->position)->toBe(1)
        ->and($room->room_type_id)->toBe($setup['type']->id)
        ->and($room->adults)->toBe(2)
        ->and($room->line_total)->toBe($quote->quoted_total)
        ->and($room->children->pluck('age')->all())->toBe([1]);

    bookQuote($setup['property'], $quote)->assertSessionHasNoErrors();

    $unit = ReservationUnit::query()->where('reservation_id', $quote->fresh()->reservation_id)->sole();
    expect($unit->adults)->toBe(2)
        ->and($unit->children)->toBe(1);
});

test('CheckRoomsAndPrices offers nothing outside the booking window and refuses a bad date', function () {
    $setup = conciergeQuoteSetup();
    $tool = app(CheckRoomsAndPrices::class, ['property' => $setup['property']]);

    $result = json_decode((string) $tool->handle(new ToolRequest(quoteToolInput(['arrival_date' => '2027-05-01', 'departure_date' => '2027-05-03']))), true);

    expect($result['rooms'])->toBe([])
        ->and($result['note'])->toContain('6 months ahead');
    expect(fn () => $tool->handle(new ToolRequest(quoteToolInput(['departure_date' => '2026-11-01']))))->toThrow(ValidationException::class);
});

test('SendQuoteLink saves a quote and returns its link, or says why it could not', function () {
    $setup = conciergeQuoteSetup();
    $tool = app(SendQuoteLink::class, ['property' => $setup['property']]);

    $sent = json_decode((string) $tool->handle(new ToolRequest(quoteToolInput(['room_type_id' => $setup['type']->id, 'rate_plan_id' => $setup['breakfast']->id]))), true);
    $quote = ConciergeQuote::query()->sole();

    expect($sent)->sent->toBeTrue()
        ->quote_id->toBe($quote->id)
        ->url->toBe(url("/stay/{$setup['property']->code}/quote/{$quote->token}"))
        ->total->toBe('260.00');

    $refused = json_decode((string) $tool->handle(new ToolRequest(quoteToolInput(['room_type_id' => $setup['type']->id, 'rate_plan_id' => $setup['staff']->id]))), true);

    expect($refused['sent'])->toBeFalse()
        ->and(ConciergeQuote::query()->count())->toBe(1);
});

test('a new quote link ends the earlier open links of the same chat only', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create();
    $otherThread = AiThread::factory()->for($setup['property'])->create();
    $earlier = savedConciergeQuote($setup, $setup['breakfast'], ['ai_turn_id' => AiTurn::factory()->create(['ai_thread_id' => $thread->id])->id]);
    $booked = savedConciergeQuote($setup, $setup['breakfast'], [
        'ai_turn_id' => AiTurn::factory()->create(['ai_thread_id' => $thread->id])->id,
        'reservation_id' => Reservation::factory()->for($setup['property'])->create()->id,
    ]);
    $otherChat = savedConciergeQuote($setup, $setup['breakfast'], ['ai_turn_id' => AiTurn::factory()->create(['ai_thread_id' => $otherThread->id])->id]);
    $bookedExpiry = $booked->fresh()->expires_at;

    $sent = json_decode((string) app(SendQuoteLink::class, ['property' => $setup['property'], 'thread' => $thread])
        ->handle(new ToolRequest(quoteToolInput(['room_type_id' => $setup['type']->id, 'rate_plan_id' => $setup['roomOnly']->id]))), true);

    expect($sent['earlier_link_replaced'])->toBeTrue()
        ->and($earlier->fresh()->expires_at->isFuture())->toBeFalse()
        ->and($booked->fresh()->expires_at->equalTo($bookedExpiry))->toBeTrue()
        ->and($otherChat->fresh()->expires_at->isFuture())->toBeTrue()
        ->and(ConciergeQuote::query()->findOrFail($sent['quote_id'])->expires_at->isFuture())->toBeTrue();
});

test('a turn that sent a quote is logged as QuoteSent and linked to the quote', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create();
    $quote = savedConciergeQuote($setup, $setup['breakfast']);
    $result = new ToolResult('call_1', 'SendQuoteLink', [], json_encode(['sent' => true, 'quote_id' => $quote->id]));

    $turn = app(RecordAiTurn::class)($thread, 'test-model', new TextUsage, 100, [$result]);

    expect($turn->outcome)->toBe(AiOutcome::QuoteSent)
        ->and($quote->fresh()->ai_turn_id)->toBe($turn->id);
});

test('booking a quote marks the turn that sent it as Booked', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create();
    $turn = AiTurn::factory()->create(['ai_thread_id' => $thread->id, 'outcome' => AiOutcome::QuoteSent]);
    $quote = savedConciergeQuote($setup, $setup['breakfast'], ['ai_turn_id' => $turn->id]);

    bookQuote($setup['property'], $quote)->assertSessionHasNoErrors();

    expect($turn->fresh())->outcome->toBe(AiOutcome::Booked)
        ->reservation_id->toBe($quote->fresh()->reservation_id);
});

test('the instructions give today at the property', function () {
    $setup = conciergeQuoteSetup();
    $thread = AiThread::factory()->for($setup['property'])->create();

    expect(app(AssistantInstructions::class)->for($thread))->toContain('Today at the property is Wednesday 14 October 2026 (2026-10-14).')
        ->toContain('"nov" is November 2026, "jul" is July 2027. Never ask the guest which year.');
});

test('CheckRoomsAndPrices offers room sets and the age note when no single room fits', function () {
    $setup = roomSetSetup();
    PropertyAgeGroup::factory()->for($setup['property'])->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 11]);
    $tool = app(CheckRoomsAndPrices::class, ['property' => $setup['property']]);

    $result = json_decode((string) $tool->handle(new ToolRequest(quoteToolInput(['child_ages' => [14]]))), true);
    $typeId = $setup['type']->id;

    expect($result['rooms'])->toBe([])
        ->and($result['age_note'])->toBe('Guests aged 12 and above count as adults, so your child counts as an adult.')
        ->and($result['note'])->toContain('room sets')
        ->and($result['room_sets'])->toBe([[
            'name' => '2× Deluxe Double',
            'room_type_ids' => [$typeId, $typeId],
            'rooms' => [
                ['room_type_id' => $typeId, 'room' => 'Deluxe Double', 'adults' => 2, 'child_ages' => []],
                ['room_type_id' => $typeId, 'room' => 'Deluxe Double', 'adults' => 1, 'child_ages' => []],
            ],
            'plans' => [
                ['rate_plan_id' => $setup['roomOnly']->id, 'plan' => 'Room only', 'total' => '400.00', 'currency' => 'MYR', 'current_choice' => false],
                ['rate_plan_id' => $setup['breakfast']->id, 'plan' => 'With breakfast', 'total' => '520.00', 'currency' => 'MYR', 'current_choice' => false],
            ],
        ]]);
});

test('the age note names no cut-off for an age between two groups, and every age without groups', function () {
    $setup = conciergeQuoteSetup();
    $tool = app(CheckRoomsAndPrices::class, ['property' => $setup['property']]);
    $note = fn (array $ages = [8]): ?string => json_decode((string) $tool->handle(new ToolRequest(quoteToolInput(['adults' => 1, 'child_ages' => $ages]))), true)['age_note'];

    expect($note())->toBe('Guests of every age count as adults, so your child counts as an adult.')
        ->and($note([8, 10]))->toBe('Guests of every age count as adults, so your children count as adults.');

    PropertyAgeGroup::factory()->for($setup['property'])->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    PropertyAgeGroup::factory()->for($setup['property'])->create(['label' => 'Teen', 'min_age' => 12, 'max_age' => 17]);

    expect($note())->toBeNull();
});

test('CheckRoomsAndPrices hands over a party above the room limit, and offers no sets in the booking engine chat', function () {
    $setup = roomSetSetup();
    $setup['property']->settings->forceFill(['ai_max_quote_rooms' => 1])->save();

    $result = json_decode((string) app(CheckRoomsAndPrices::class, ['property' => $setup['property']])->handle(new ToolRequest(quoteToolInput(['adults' => 3]))), true);

    expect($result['room_sets'])->toBe([])
        ->and($result['note'])->toContain('Hand over for a group booking');

    $setup['property']->settings->forceFill(['ai_max_quote_rooms' => 4])->save();
    $thread = AiThread::factory()->for($setup['property'])->create(['place' => AiPlace::BookingEngine]);

    $result = json_decode((string) app(CheckRoomsAndPrices::class, ['property' => $setup['property'], 'thread' => $thread])->handle(new ToolRequest(quoteToolInput(['adults' => 3]))), true);

    expect($result['room_sets'])->toBe([]);
});

test('SendQuoteLink books a room set the server works out again, and marks it the current choice', function () {
    $setup = roomSetSetup();
    $typeId = $setup['type']->id;
    $thread = AiThread::factory()->for($setup['property'])->create();

    $sent = json_decode((string) app(SendQuoteLink::class, ['property' => $setup['property']])
        ->handle(new ToolRequest(quoteToolInput(['adults' => 3, 'room_type_ids' => [$typeId, $typeId], 'rate_plan_id' => $setup['breakfast']->id]))), true);
    $quote = ConciergeQuote::query()->with('rooms')->sole();

    expect($sent)->sent->toBeTrue()
        ->room->toBe('2× Deluxe Double')
        ->total->toBe('520.00')
        ->rooms->toBe([
            ['room' => 'Deluxe Double', 'adults' => 2, 'child_ages' => []],
            ['room' => 'Deluxe Double', 'adults' => 1, 'child_ages' => []],
        ])
        ->and($quote->rooms->pluck('line_total')->all())->toBe(['260.00', '260.00']);

    $quote->update(['ai_turn_id' => AiTurn::factory()->create(['ai_thread_id' => $thread->id])->id]);
    $checked = json_decode((string) app(CheckRoomsAndPrices::class, ['property' => $setup['property'], 'thread' => $thread])->handle(new ToolRequest(quoteToolInput(['adults' => 3]))), true);

    expect(array_column($checked['room_sets'][0]['plans'], 'current_choice'))->toBe([false, true])
        ->and($checked['current_choice_unavailable'])->toBeNull();
});

test('SendQuoteLink refuses a room set that is not offered for the party', function () {
    $setup = roomSetSetup();
    $other = RoomType::factory()->for($setup['property'])->create();

    $sent = json_decode((string) app(SendQuoteLink::class, ['property' => $setup['property']])
        ->handle(new ToolRequest(quoteToolInput(['adults' => 3, 'room_type_ids' => [$setup['type']->id, $other->id], 'rate_plan_id' => $setup['breakfast']->id]))), true);

    expect($sent['sent'])->toBeFalse()
        ->and($sent['note'])->toContain('Check rooms again')
        ->and(ConciergeQuote::query()->count())->toBe(0);
});
