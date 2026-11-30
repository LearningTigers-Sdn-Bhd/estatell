<?php

use App\Actions\Transfers\SyncTransfersToStay;
use App\Enums\TransportMode;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/TransferHelpers.php';
require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration puts transfers with the same date, direction, time, van and driver on one stored run', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $van = TransportVehicle::factory()->road()->for($property)->create();
    $driver = TransportCrewMember::factory()->driver()->for($property)->create();
    $otherUnit = ReservationUnit::factory()->for($fixture['reservation'])->create(['property_id' => $property->id, 'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22']);
    $make = fn (ReservationUnit $unit, string $time): UnitTransportLeg => UnitTransportLeg::factory()->road()->create(['property_id' => $property->id, 'reservation_unit_id' => $unit->id, 'transport_route_id' => $fixture['in']->id, 'pickup_time' => $time]);
    $first = $make($fixture['unit'], '10:30');
    $second = $make($otherUnit, '10:30');
    $alone = UnitTransportLeg::factory()->road()->create(['property_id' => $property->id, 'reservation_unit_id' => $otherUnit->id, 'direction' => 'out', 'transport_route_id' => $fixture['out']->id, 'pickup_time' => '11:00']);

    atTransportMigration('2026_11_30_025003_store_van_runs', function ($migration) use ($first, $second, $alone, $van, $driver) {
        $migration->down();

        expect(Schema::hasColumn('unit_transfers', 'transfer_vehicle_id'))->toBeTrue();
        DB::table('unit_transfers')->whereIn('id', [$first->id, $second->id])->update(['transfer_vehicle_id' => $van->id, 'transfer_driver_id' => $driver->id]);

        $migration->up();

        expect(DB::table('unit_transfers')->where('id', $alone->id)->value('transport_run_id'))->toBeNull();
    });

    $run = TransportRun::query()->where('mode', TransportMode::Road->value)->sole();

    expect(Schema::hasColumn('unit_transfers', 'transfer_vehicle_id'))->toBeFalse()
        ->and(movedTransfer($first)->transport_run_id)->toBe($run->id)
        ->and(movedTransfer($second)->transport_run_id)->toBe($run->id)
        ->and($run->date->toDateString())->toBe('2026-10-20')
        ->and($run->leaves_at)->toBe('10:30:00')
        ->and(vanRunPicks(movedTransfer($first)))->toBe([$van->id, $driver->id]);
});

test('a van run follows its transfers: a new date or time moves them, and a run left empty is removed', function () {
    $fixture = transferFixture();
    $van = TransportVehicle::factory()->road()->for($fixture['property'])->create();
    $transfer = putOnVanRun(UnitTransportLeg::factory()->road()->create(['property_id' => $fixture['property']->id, 'reservation_unit_id' => $fixture['unit']->id, 'transport_route_id' => $fixture['in']->id, 'pickup_time' => '10:30']), $van->id, null);
    $firstRun = $transfer->transport_run_id;

    $transfer->update(['pickup_time' => '11:00']);
    putOnVanRun($transfer, $van->id, null);

    expect($transfer->transport_run_id)->not->toBe($firstRun)
        ->and(TransportRun::query()->find($firstRun))->toBeNull()
        ->and(TransportRun::query()->find($transfer->transport_run_id)?->leaves_at)->toBe('11:00:00');

    $fixture['unit']->update(['arrival_date' => '2026-10-21']);
    app(SyncTransfersToStay::class)($fixture['unit']);

    expect(TransportRun::query()->find($transfer->refresh()->transport_run_id)?->date->toDateString())->toBe('2026-10-21')
        ->and(TransportRun::query()->where('mode', TransportMode::Road->value)->count())->toBe(1);

    putOnVanRun($transfer, null, null);

    expect($transfer->transport_run_id)->toBeNull()
        ->and(TransportRun::query()->where('mode', TransportMode::Road->value)->count())->toBe(0);
});
