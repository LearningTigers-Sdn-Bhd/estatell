<?php

use App\Actions\Transportation\ClearTransportLeg;
use App\Actions\Transportation\SetTransportLeg;
use App\Actions\Transportation\SetTransportLegs;
use App\Data\Concierge\ConciergePlanData;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransactionCategory;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\TransportRoute;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Services\Concierge\ConciergePlans;
use App\Services\Reservations\AddOnLabel;
use App\Services\Transfers\TransferLabel;
use App\Services\Transportation\CopyableLegs;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/BoatSailingHelpers.php';
require_once __DIR__.'/../Support/TransportLegHelpers.php';

/**
 * A property with boats and land transfers, two road routes (Kota Kinabalu to Sandakan with a shared fare, and Sandakan
 * to the lodge) and a confirmed unit. See docs/24-transportation/11-multi-leg-transfers.md.
 *
 * @return array<string, mixed>
 */
function partsSetup(): array
{
    $setup = sailingSetup();
    Feature::for($setup['property'])->activate(Transportation::class, ['boat', 'road']);
    $fare = ChargeItem::factory()->for($setup['property'])->create(['name' => 'KK van', 'default_amount' => '60.00', 'active' => true]);
    $fare->transactionCode->update(['category' => TransactionCategory::Transport]);
    $long = TransportRoute::factory()->road()->for($setup['property'])->create(['name' => 'Kota Kinabalu to Sandakan', 'per_person_charge_item_id' => $fare->id]);
    $short = TransportRoute::factory()->road()->for($setup['property'])->create(['name' => 'Sandakan to lodge']);

    return $setup + ['long' => $long, 'short' => $short, 'fare' => $fare, 'unit' => sailingUnit($setup['property'])];
}

/** @return list<array{int, int|null}> Each road in part with its route, by part. */
function roadInParts(): array
{
    return UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('direction', 'in')->orderBy('part')->get()
        ->map(fn (UnitTransportLeg $leg): array => [$leg->part, $leg->transport_route_id])->all();
}

test('a transfer takes a second part with its own route, time, charge and handover note', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);

    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '06:00'));
    $result = $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 2, handoverNote: ' Mile 32 Shell station '));

    $second = UnitTransportLeg::query()->where('part', 2)->sole();

    expect($result->isRefused())->toBeFalse()
        ->and(roadInParts())->toBe([[1, $setup['long']->id], [2, $setup['short']->id]])
        ->and($second->pickup_time)->toBe('11:30:00')
        ->and($second->handover_note)->toBe('Mile 32 Shell station')
        ->and(UnitAddOn::query()->sole()->charge_item_id)->toBe($setup['fare']->id)
        ->and(Activity::query()->where('event', 'reservation.transport_leg_set')->latest('id')->first()->description)
        ->toBe('Transfer in, part 2: In package, Sandakan to lodge at 11:30.');
});

test('a part needs the part before it, a boat leg has one part, and a transfer at most five', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);

    expect($set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 2))->refusal)->toBe('previous_part_missing')
        ->and($set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 6))->refusal)->toBe('part_not_allowed')
        ->and($set($setup['owner'], $setup['unit'], new TransportLegData(TransportMode::Boat, TransportDirection::In, TransportChargeType::PerPerson, departureId: $setup['departure']->id, part: 2))->refusal)->toBe('part_not_allowed')
        ->and(UnitTransportLeg::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'reservation.transport_leg_set')->exists())->toBeFalse();
});

test('clearing a part moves the parts after it down, so parts keep no gaps', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '06:00'));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 2));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['long']->id, '14:00', part: 3));

    $result = app(ClearTransportLeg::class)($setup['owner'], $setup['unit'], TransportMode::Road, TransportDirection::In, 1);

    expect($result->isRefused())->toBeFalse()
        ->and(roadInParts())->toBe([[1, $setup['short']->id], [2, $setup['long']->id]])
        ->and(UnitAddOn::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'reservation.transport_leg_cleared')->sole()->properties['part'])->toBe(1);
});

test('Set transport clears from the last part down, then sets from the first part up', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '06:00'));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 2));

    $result = app(SetTransportLegs::class)($setup['owner'], $setup['unit']->reservation, [$setup['unit']->id => [
        'road.in' => roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30'),
        'road.in.2' => null,
        'road.out' => roadLeg(TransportDirection::Out, TransportChargeType::Included, $setup['short']->id, '09:00'),
        'road.out.2' => roadLeg(TransportDirection::Out, TransportChargeType::Included, $setup['long']->id, '12:00'),
    ]]);

    $out = UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('direction', 'out')->orderBy('part')->pluck('transport_route_id')->all();

    expect($result->isRefused())->toBeFalse()
        ->and(roadInParts())->toBe([[1, $setup['short']->id]])
        ->and($out)->toBe([$setup['short']->id, $setup['long']->id]);
});

test('Add unit copies every part, and skips the parts after one whose route is turned off', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '06:00'));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 2, handoverNote: 'Mile 32'));
    $copy = app(CopyableLegs::class);

    $copied = $copy->forNewUnit($setup['unit']->reservation, $setup['property']);

    expect(array_map(fn (TransportLegData $leg): array => [$leg->part, $leg->routeId, $leg->handoverNote], $copied['legs']))
        ->toBe([[1, $setup['long']->id, null], [2, $setup['short']->id, 'Mile 32']]);

    $setup['long']->update(['active' => false]);

    expect($copy->forNewUnit($setup['unit']->reservation, $setup['property']))
        ->toBe(['legs' => [], 'skipped' => ['Transfer in', 'Transfer in, part 2']]);
});

test('the Transport tab shows a row per part, adds a part through the one leg route, and removes one by its part', function () {
    $setup = partsSetup();
    app(SetTransportLeg::class)($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '06:00'));
    $params = ['property' => $setup['property']->code, 'reservation' => $setup['unit']->reservation_id, 'unit' => $setup['unit']->id, 'mode' => 'road', 'direction' => 'in'];

    $this->actingAs($setup['owner'])
        ->put(route('reservations.units.transport.set', $params), ['charge_type' => 'included', 'transport_route_id' => $setup['short']->id, 'time' => '11:30', 'part' => 2, 'handover_note' => 'Mile 32'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Transfer in, part 2 saved.']);

    $this->get(route('reservations.transport', [$setup['property']->code, $setup['unit']->reservation_id]))
        ->assertInertia(fn ($page) => $page
            ->where('newTransferChargeType', null)
            ->where('legRows.0.part', 1)
            ->where('legRows.0.partCount', 2)
            ->where('legRows.0.canAddPart', false)
            ->where('legRows.1.direction', 'in')
            ->where('legRows.1.part', 2)
            ->where('legRows.1.handoverNote', 'Mile 32')
            ->where('legRows.1.canAddPart', true)
            ->where('legRows.2.mode', 'boat'));

    $this->get(route('reservations.show', [$setup['property']->code, $setup['unit']->reservation_id]))
        ->assertInertia(fn ($page) => $page->where('unit.transferIn', '06:00 Shared · 2 parts'));

    $this->delete(route('reservations.units.transport.clear', [...$params, 'part' => 1]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Transfer in removed.']);

    expect(roadInParts())->toBe([[1, $setup['short']->id]]);
});

test('Set transport with No transfer removes every part of the transfer', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '06:00'));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 2));

    $this->actingAs($setup['owner'])
        ->put(route('reservations.transport.set-many', [$setup['property']->code, $setup['unit']->reservation_id]), ['units' => [['unit_id' => $setup['unit']->id, 'transfer_in' => null]]])
        ->assertSessionHasNoErrors();

    expect(roadInParts())->toBe([]);
});

test('a charge for a later part names the part on the folio', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '06:00'));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '11:30', part: 2));

    expect(AddOnLabel::for(UnitAddOn::query()->with(['chargeItem', 'ageGroup', 'legLinks.unitTransportLeg'])->sole()))->toBe('KK van · Transfer in, part 2');
});

test('the one-line label and the guest\'s plans read every part', function () {
    $setup = partsSetup();
    $set = app(SetTransportLeg::class);
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['long']->id, '06:00', flightNumber: 'AK 6231'));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $setup['short']->id, '11:30', part: 2, handoverNote: 'Mile 32'));
    $unit = $setup['unit']->fresh(['transfers.transportRoute', 'property']);

    $plans = app(ConciergePlans::class)->forStay($unit, CarbonImmutable::parse('2026-10-20'));

    expect(app(TransferLabel::class)->forUnit($unit, TransportDirection::In))->toBe('06:00 · '.$setup['long']->place.' · AK 6231 · Shared · 2 parts')
        ->and(array_map(fn (ConciergePlanData $plan): string => "{$plan->time} {$plan->detail}", $plans))
        ->toBe(['06:00 Flight AK 6231 · Shared van', '11:30 Change vehicles: Mile 32 · In your package']);
});
