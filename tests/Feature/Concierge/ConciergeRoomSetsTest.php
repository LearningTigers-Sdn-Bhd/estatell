<?php

use App\Data\Kiosk\KioskWalkInData;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Concierge\ConciergeRoomSet;
use App\Services\Concierge\ConciergeRoomSetPlan;
use App\Services\Concierge\ConciergeRoomSetRoom;
use App\Services\Concierge\ConciergeRoomSets;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';

/**
 * The quote setup with Deluxe Double cut to 2 adults and 1 child, and a second free room (102), so 3 adults need two
 * rooms. Room only is 100 a night, With breakfast 130.
 *
 * @return array<string, mixed>
 */
function roomSetSetup(): array
{
    $setup = conciergeQuoteSetup();
    $setup['type']->forceFill(['max_adults' => 2, 'max_children' => 1])->save();
    Room::factory()->for($setup['property'])->create(['room_type_id' => $setup['type']->id, 'number' => '102']);

    return $setup;
}

/**
 * @param  list<int>  $childAges
 */
function roomSetSearch(int $adults, array $childAges = []): KioskWalkInData
{
    return new KioskWalkInData(CarbonImmutable::parse('2026-11-02'), 2, $adults, $childAges);
}

/**
 * @return list<array{rooms: list<string>, plans: array<string, string>}>
 */
function roomSetSummary(array $sets): array
{
    return array_map(fn (ConciergeRoomSet $set): array => [
        'rooms' => array_map(fn (ConciergeRoomSetRoom $room): string => $room->roomType->name.' '.$room->adults.'A'.($room->childAges === [] ? '' : ' '.implode(',', $room->childAges)), $set->rooms),
        'plans' => collect($set->plans)->mapWithKeys(fn (ConciergeRoomSetPlan $plan): array => [$plan->ratePlan->name => (string) $plan->total->getAmount()])->all(),
    ], $sets);
}

it('splits 3 adults into two rooms with one total per plan', function () {
    $setup = roomSetSetup();

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(3));

    expect($list->overLimit)->toBeFalse()
        ->and(roomSetSummary($list->sets))->toBe([[
            'rooms' => ["{$setup['type']->name} 2A", "{$setup['type']->name} 1A"],
            'plans' => ['Room only' => '400.00', 'With breakfast' => '520.00'],
        ]]);
});

it('offers no sets when one room fits the party', function () {
    $setup = roomSetSetup();

    expect(app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(2, [5]))->sets)->toBe([]);
});

it('places children with adults within each room limit', function () {
    $setup = roomSetSetup();

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(2, [5, 8]));

    expect(roomSetSummary($list->sets)[0]['rooms'])->toBe(["{$setup['type']->name} 1A 5", "{$setup['type']->name} 1A 8"]);
});

it('mixes room types and lists the cheapest set first', function () {
    $setup = roomSetSetup();
    $single = RoomType::factory()->for($setup['property'])->create(['name' => 'Single', 'max_adults' => 1, 'max_children' => 0, 'base_occupancy' => 1]);
    Room::factory()->for($setup['property'])->create(['room_type_id' => $single->id, 'number' => '201']);
    $single->ratePlans()->attach($setup['roomOnly']);
    foreach (['2026-11-02', '2026-11-03'] as $date) {
        Rate::factory()->create(['rate_plan_id' => $setup['roomOnly']->id, 'room_type_id' => $single->id, 'date' => $date, 'amount' => '60.00']);
    }

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(3));

    expect(roomSetSummary($list->sets))->toBe([
        ['rooms' => ["{$setup['type']->name} 2A", 'Single 1A'], 'plans' => ['Room only' => '320.00']],
        ['rooms' => ["{$setup['type']->name} 2A", "{$setup['type']->name} 1A"], 'plans' => ['Room only' => '400.00', 'With breakfast' => '520.00']],
    ]);
});

it('offers no sets when too few rooms are free', function () {
    $setup = conciergeQuoteSetup();
    $setup['type']->forceFill(['max_adults' => 2, 'max_children' => 1])->save();

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(3));

    expect($list->sets)->toBe([])->and($list->overLimit)->toBeFalse();
});

it('hands over when the party needs more rooms than the hotel allows', function () {
    $setup = roomSetSetup();
    $setup['property']->settings->forceFill(['ai_max_quote_rooms' => 1])->save();

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(3));

    expect($list->sets)->toBe([])->and($list->overLimit)->toBeTrue();
});

it('leaves out a plan whose rooms per booking does not allow the set', function () {
    $setup = roomSetSetup();
    $setup['roomOnly']->forceFill(['max_rooms' => 1])->save();

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(3));

    expect(array_keys(roomSetSummary($list->sets)[0]['plans']))->toBe(['With breakfast']);

    RatePlan::query()->whereKey($setup['breakfast']->id)->update(['max_rooms' => 1]);

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(3));

    expect($list->sets)->toBe([])->and($list->overLimit)->toBeTrue();
});

it('keeps the two cheapest plans of each set when the list is long', function () {
    $setup = roomSetSetup();
    foreach (['Half board' => '150.00', 'Full board' => '170.00'] as $name => $amount) {
        quotePlan($setup['property'], $setup['type'], $name, $amount, online: true);
    }
    $single = RoomType::factory()->for($setup['property'])->create(['name' => 'Single', 'max_adults' => 1, 'max_children' => 0, 'base_occupancy' => 1]);
    Room::factory()->for($setup['property'])->create(['room_type_id' => $single->id, 'number' => '201']);
    foreach (RatePlan::query()->where('property_id', $setup['property']->id)->where('bookable_online', true)->get() as $plan) {
        $single->ratePlans()->attach($plan);
        foreach (['2026-11-02', '2026-11-03'] as $date) {
            Rate::factory()->create(['rate_plan_id' => $plan->id, 'room_type_id' => $single->id, 'date' => $date, 'amount' => '60.00']);
        }
    }

    $list = app(ConciergeRoomSets::class)->forParty($setup['property'], roomSetSearch(3));

    expect($list->sets)->toHaveCount(2)
        ->and(array_map(fn (array $set): array => array_keys($set['plans']), roomSetSummary($list->sets)))->toBe([
            ['Room only', 'With breakfast'],
            ['Room only', 'With breakfast'],
        ]);
});
