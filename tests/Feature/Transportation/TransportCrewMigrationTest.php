<?php

use App\Models\TransportCrewMember;
use App\Models\TransportDeparture;
use App\Models\UnitTransportLeg;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/TransferHelpers.php';
require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration copies boat crew and drivers into one list, merges a driver with the crew member of the same name, and moves every reference', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $ali = TransportCrewMember::factory()->for($property)->create(['name' => 'Ali', 'phone' => null]);
    $departure = TransportDeparture::factory()->for($property)->create();
    $departure->crew()->attach($ali->id, ['in_charge' => true]);
    $transfer = UnitTransportLeg::factory()->road()->create([
        'property_id' => $property->id,
        'reservation_unit_id' => $fixture['unit']->id,
        'transport_route_id' => $fixture['in']->id,
    ]);
    $crewBefore = TransportCrewMember::query()->count();

    atTransportMigration('2026_11_30_020325_create_transport_crew_table', function ($migration) use ($property, $ali, $transfer) {
        $migration->down();

        // Back to two lists: the drivers are "ALI" of Kina Tours (the same person as the crew member Ali) and Ah Seng.
        DB::table('transfer_drivers')->delete();
        DB::table('transfer_drivers')->insert([
            ['id' => $ali->id + 500, 'property_id' => $property->id, 'name' => 'ALI', 'phone' => '+60 12 111 2222', 'subcontractor' => 'Kina Tours', 'active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $ali->id + 501, 'property_id' => $property->id, 'name' => 'Ah Seng', 'phone' => null, 'subcontractor' => null, 'active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('unit_transfers')->where('id', $transfer->id)->update(['transfer_driver_id' => $ali->id + 500]);

        $migration->up();
    });

    // The table is back as that migration made it, before deleted_at.
    $merged = TransportCrewMember::query()->withoutGlobalScope(SoftDeletingScope::class)->findOrFail($ali->id);

    expect(Schema::hasTable('boat_crew_members'))->toBeFalse()
        ->and(Schema::hasTable('transfer_drivers'))->toBeFalse()
        ->and(TransportCrewMember::query()->withoutGlobalScope(SoftDeletingScope::class)->count())->toBe($crewBefore + 1)
        ->and($merged->name)->toBe('Ali')
        ->and($merged->works_for)->toBe('Kina Tours')
        ->and($merged->phone)->toBe('+60 12 111 2222')
        ->and(TransportCrewMember::query()->withoutGlobalScope(SoftDeletingScope::class)->where('name', 'Ah Seng')->exists())->toBeTrue()
        ->and(vanRunPicks(movedTransfer($transfer))[1])->toBe($ali->id)
        ->and($departure->crew()->withoutGlobalScope(SoftDeletingScope::class)->pluck('transport_crew.id')->all())->toBe([$ali->id]);
});

test('two crew members of one property may not share a name, ignoring case', function () {
    $property = transferFixture()['property'];
    TransportCrewMember::factory()->for($property)->create(['name' => 'Din']);

    expect(fn () => TransportCrewMember::factory()->for($property)->create(['name' => 'DIN']))->toThrow(QueryException::class);
});
