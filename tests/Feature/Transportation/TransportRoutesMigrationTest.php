<?php

use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\Property;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Support/TransportMigrationHelpers.php';

test('the migration puts each property\'s departures on one boat route per pick-up point, whatever the direction', function () {
    $sandBay = Property::factory()->create();
    $other = Property::factory()->create();
    $in = TransportDeparture::factory()->for($sandBay)->create(['pickup_point' => 'Terminal Feri Menumbok', 'leaves_at' => '06:00', 'arrives_at' => '07:00']);
    $in2 = TransportDeparture::factory()->for($sandBay)->create(['pickup_point' => 'Terminal Feri Menumbok', 'leaves_at' => '08:00', 'arrives_at' => '11:00']);
    $out = TransportDeparture::factory()->for($sandBay)->out()->create(['pickup_point' => 'Terminal Labuan', 'leaves_at' => '14:00', 'arrives_at' => '16:00']);
    $none = TransportDeparture::factory()->for($other)->create(['pickup_point' => null]);
    atTransportMigration('2026_11_30_021233_create_transport_routes_table', function ($migration) use ($sandBay, $in, $in2, $out, $none) {
        $migration->down();

        expect(Schema::hasTable('boat_departures'))->toBeTrue();
        // Spelling differs from the first departure's: the route keeps the first spelling.
        DB::table('boat_departures')->where('id', $in2->id)->update(['pickup_point' => ' terminal feri menumbok ']);

        $migration->up();

        $routes = TransportRoute::query()->withoutGlobalScope(SoftDeletingScope::class)->where('property_id', $sandBay->id)->orderBy('name')->get();

        expect(Schema::hasTable('boat_departures'))->toBeFalse()
            ->and($routes->pluck('name')->all())->toBe(['Terminal Feri Menumbok', 'Terminal Labuan'])
            ->and($routes->every(fn (TransportRoute $route): bool => $route->mode === TransportMode::Boat))->toBeTrue()
            ->and($in->fresh()?->transport_route_id)->toBe($routes[0]->id)
            ->and($in2->fresh()?->transport_route_id)->toBe($routes[0]->id)
            ->and($out->fresh()?->transport_route_id)->toBe($routes[1]->id)
            ->and($out->fresh()?->direction)->toBe(TransportDirection::Out)
            ->and($none->fresh()?->route?->name)->toBe('Main jetty');
    });
});
