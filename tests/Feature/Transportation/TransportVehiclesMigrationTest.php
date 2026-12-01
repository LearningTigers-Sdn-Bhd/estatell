<?php

use App\Enums\TransportMode;
use App\Models\TransportDeparture;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use App\Services\Transportation\DepartureValues;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/TransferHelpers.php';
require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration copies boats and vans into one table, keeps boat ids and moves every van reference to its new id', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $boat = TransportVehicle::factory()->boat()->for($property)->create(['name' => 'MV Kina 1', 'registration' => 'TRF 1234', 'seats' => 20]);
    $van = TransportVehicle::factory()->road()->for($property)->create(['name' => 'Van 1', 'registration' => 'SA 1234 B', 'seats' => 10]);
    $departure = TransportDeparture::factory()->for($property)->create(['default_vehicle_id' => $boat->id]);
    $transfer = UnitTransportLeg::factory()->road()->create([
        'property_id' => $property->id,
        'reservation_unit_id' => $fixture['unit']->id,
        'transport_route_id' => $fixture['in']->id,
    ]);
    atTransportMigration('2026_11_30_015219_create_transport_vehicles_table', function ($migration) use ($boat, $van, $transfer) {
        DB::table('unit_transfers')->where('id', $transfer->id)->update(['transfer_vehicle_id' => $van->id]);
        $migration->down();

        expect(DB::table('boats')->where('id', $boat->id)->value('name'))->toBe('MV Kina 1')
            ->and(DB::table('transfer_vehicles')->where('id', $van->id)->value('plate'))->toBe('SA 1234 B');

        // A van whose old id is taken by a boat must get a new id, and its transfer must follow it.
        $oldVan = (array) DB::table('transfer_vehicles')->where('id', $van->id)->first();
        DB::table('transfer_vehicles')->insert(['id' => $boat->id + 1000, 'name' => 'Van 1 (moved)'] + $oldVan);
        DB::table('unit_transfers')->where('id', $transfer->id)->update(['transfer_vehicle_id' => $boat->id + 1000]);
        DB::table('transfer_vehicles')->where('id', $van->id)->delete();

        $migration->up();
    });

    $copiedVan = TransportVehicle::query()->ofMode(TransportMode::Road)->where('property_id', $property->id)->sole();

    expect(Schema::hasTable('boats'))->toBeFalse()
        ->and(Schema::hasTable('transfer_vehicles'))->toBeFalse()
        ->and(TransportVehicle::query()->find($boat->id)?->name)->toBe('MV Kina 1')
        ->and(TransportVehicle::query()->find($boat->id)?->mode)->toBe(TransportMode::Boat)
        ->and($copiedVan->name)->toBe('Van 1 (moved)')
        ->and($copiedVan->registration)->toBe('SA 1234 B')
        ->and($copiedVan->seats)->toBe(10)
        ->and(vanRunPicks(movedTransfer($transfer))[0])->toBe($copiedVan->id)
        ->and(app(DepartureValues::class)->defaultVehicleId($departure->fresh()))->toBe($boat->id);
});

test('a boat and a van may share a name, but two vehicles of one mode may not', function () {
    $property = transferFixture()['property'];
    TransportVehicle::factory()->boat()->for($property)->create(['name' => 'Kingfisher']);
    TransportVehicle::factory()->road()->for($property)->create(['name' => 'Kingfisher']);

    expect(fn () => TransportVehicle::factory()->road()->for($property)->create(['name' => 'kingfisher']))->toThrow(QueryException::class);
});
