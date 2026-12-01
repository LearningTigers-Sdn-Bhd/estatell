<?php

use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\Property;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration turns the Boats and Transfers features into one Transportation feature with the matching modes', function () {
    $boatsOnly = Property::factory()->create();
    $both = Property::factory()->create();
    $neither = Property::factory()->create();
    Feature::for($boatsOnly)->activate(Transportation::class, ['boat']);
    Feature::for($both)->activate(Transportation::class, ['boat', 'road']);

    atTransportMigration('2026_11_30_045450_merge_boats_and_transfers_into_transportation_feature', function ($migration) use ($neither) {
        $migration->down();

        expect(DB::table('features')->where('name', 'transportation')->exists())->toBeFalse()
            ->and(DB::table('features')->where('name', 'boats')->count())->toBe(2)
            ->and(DB::table('features')->where('name', 'transfers')->count())->toBe(1);

        // Pennant stores a resolved "off" as false; it must not turn the feature on.
        DB::table('features')->insert(['name' => 'boats', 'scope' => Feature::serializeScope($neither), 'value' => 'false', 'created_at' => now(), 'updated_at' => now()]);

        $migration->up();
    });

    Feature::flushCache();

    expect(Transportation::modes($boatsOnly))->toBe([TransportMode::Boat])
        ->and(Transportation::modes($both))->toBe([TransportMode::Boat, TransportMode::Road])
        ->and(Transportation::modes($neither))->toBe([])
        ->and(DB::table('features')->whereIn('name', ['boats', 'transfers'])->exists())->toBeFalse();
});
