<?php

use App\Enums\TransportMode;
use App\Models\TransportRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/BoatSailingHelpers.php';
require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration turns boat sailings into boat runs, keeping their ids and crew', function () {
    $setup = sailingSetup();
    $sailing = TransportRun::factory()->forDeparture($setup['departure'])->create(['vehicle_id' => $setup['spare']->id]);
    $sailing->crew()->attach($setup['razak']->id, ['in_charge' => true]);

    atTransportMigration('2026_11_30_023100_rename_boat_sailings_to_transport_runs', function ($migration) use ($sailing) {
        $migration->down();

        expect(DB::table('boat_sailings')->where('id', $sailing->id)->exists())->toBeTrue()
            ->and(DB::table('boat_sailing_crew')->where('boat_sailing_id', $sailing->id)->count())->toBe(1);

        $migration->up();
    });

    expect(Schema::hasTable('boat_sailings'))->toBeFalse()
        ->and($sailing->fresh()?->mode)->toBe(TransportMode::Boat)
        ->and($sailing->fresh()?->vehicle_id)->toBe($setup['spare']->id)
        ->and($sailing->crew()->pluck('transport_crew.id')->all())->toBe([$setup['razak']->id]);
});
