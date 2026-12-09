<?php

use App\Enums\TransportMode;
use App\Models\UnitTransportLeg;
use Illuminate\Database\Migrations\Migration;

/**
 * The Transportation migrations, in the order they run. A test of one of them rolls back the later ones first, so it
 * meets the schema that migration was written for. See docs/24-transportation/02-data-model.md#data-migration.
 */
const TRANSPORT_MIGRATIONS = [
    '2026_11_30_015219_create_transport_vehicles_table',
    '2026_11_30_020325_create_transport_crew_table',
    '2026_11_30_021233_create_transport_routes_table',
    '2026_11_30_023100_rename_boat_sailings_to_transport_runs',
    '2026_11_30_025003_store_van_runs',
    '2026_11_30_030419_rename_unit_boat_trips_to_unit_transport_legs',
    '2026_11_30_030744_add_mode_and_charge_type_to_unit_transport_legs',
    '2026_11_30_031122_move_unit_transfers_onto_unit_transport_legs',
    '2026_11_30_041708_merge_leg_runs_and_rename_crew_columns',
    '2026_11_30_042146_rename_boat_departure_id_on_legs_and_runs',
    '2026_11_30_042855_rename_vehicle_columns_on_runs_and_departures',
    '2026_11_30_045450_merge_boats_and_transfers_into_transportation_feature',
    '2026_11_30_060622_move_transfer_routes_onto_transport_routes',
    '2026_11_30_104717_make_transport_legs_one_charge_type',
    '2026_12_09_034040_add_part_to_unit_transport_legs',
];

/**
 * Run `$test` with the schema of one Transportation migration: every later one is rolled back before and run again
 * after. `$test` gets the migration, to call its `down()` and `up()`.
 *
 * @param  Closure(Migration): void  $test
 */
function atTransportMigration(string $name, Closure $test): void
{
    $later = array_slice(TRANSPORT_MIGRATIONS, array_search($name, TRANSPORT_MIGRATIONS, true) + 1);
    $load = fn (string $file): Migration => require database_path("migrations/{$file}.php");

    foreach (array_reverse($later) as $file) {
        $load($file)->down();
    }

    $test($load($name));

    foreach ($later as $file) {
        $load($file)->up();
    }
}

/**
 * A transfer after the Transportation migrations ran again. Moving transfers onto legs gives each one a new id, so it is
 * found by its unit and direction.
 */
function movedTransfer(UnitTransportLeg $transfer): UnitTransportLeg
{
    return UnitTransportLeg::query()->ofMode(TransportMode::Road)->where('reservation_unit_id', $transfer->reservation_unit_id)->where('direction', $transfer->direction)->sole();
}
