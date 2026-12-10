<?php

use App\Actions\Transportation\SetTransportLeg;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\TransferManifestRow;
use App\Data\Transfers\TransferRunRowData;
use App\Enums\PackageStayRole;
use App\Enums\ReportKey;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Models\PackageStay;
use App\Models\TransportCrewMember;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Services\Transfers\TransferRunSheet;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/TransferHelpers.php';
require_once __DIR__.'/../Support/TransportLegHelpers.php';

/**
 * A package of two lodges, as Tanini sells it: two nights at Sepilok (the partner lodge, 0.00), then two at
 * Kinabatangan (the selling lodge). On 22 Oct Sepilok's van takes the guests to Mile 32 and Kinabatangan's van
 * collects them there. On 24 Oct Kinabatangan's van takes them to Sandakan and Kina Tours, an outside company, drives
 * the last part to Kota Kinabalu airport for a shared fare. See docs/24-transportation/11-multi-leg-transfers.md.
 *
 * @return array<string, mixed>
 */
function packageTransferWorld(): array
{
    $sepilok = transferFixture();
    $kinabatangan = transferFixture();
    $sepilok['unit']->update(['arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22']);
    $kinabatangan['unit']->update(['arrival_date' => '2026-10-22', 'departure_date' => '2026-10-24']);
    $group = PackageStay::factory()->create(['reservation_id' => $kinabatangan['reservation']->id]);
    PackageStay::factory()->create([
        'package_group_id' => $group->package_group_id,
        'reservation_id' => $sepilok['reservation']->id,
        'selling_reservation_id' => $kinabatangan['reservation']->id,
        'selling_property_id' => $kinabatangan['property']->id,
        'role' => PackageStayRole::Partner,
        'leg_order' => 1,
    ]);
    $fare = transportFare($kinabatangan['property'], attributes: ['name' => 'KK airport van', 'default_amount' => '60.00']);
    $route = fn (array $lodge, string $name, string $place, array $attributes = []): TransportRoute => TransportRoute::factory()->for($lodge['property'])->road()->create(['name' => $name, 'place' => $place, ...$attributes]);

    return [
        'sepilok' => $sepilok + ['toMile32' => $route($sepilok, 'Sepilok to Mile 32', 'Mile 32 Shell station')],
        'kinabatangan' => $kinabatangan + [
            'fromMile32' => $route($kinabatangan, 'Mile 32 to Kinabatangan', 'Mile 32 Shell station'),
            'toSandakan' => $route($kinabatangan, 'Kinabatangan to Sandakan', 'Sandakan Mile 4'),
            'toAirport' => $route($kinabatangan, 'Sandakan to KK airport', 'Kota Kinabalu Airport', ['per_person_charge_item_id' => $fare->id]),
            'van' => TransportVehicle::factory()->road()->for($kinabatangan['property'])->create(['name' => 'Lodge van']),
            'ali' => TransportCrewMember::factory()->driver()->for($kinabatangan['property'])->create(['name' => 'Ali', 'works_for' => null]),
            'ahSeng' => TransportCrewMember::factory()->driver()->for($kinabatangan['property'])->create(['name' => 'Ah Seng', 'works_for' => 'Kina Tours']),
        ],
    ];
}

/**
 * The run sheet of one lodge on one date, as "direction part/count route [handover]".
 *
 * @param  array<string, mixed>  $lodge
 * @return list<string>
 */
function sheetOf(array $lodge, string $date): array
{
    return array_map(
        fn (TransferRunRowData $row): string => "{$row->direction->value} {$row->part}/{$row->partCount} {$row->routeName}".($row->handoverNote === null ? '' : " [{$row->handoverNote}]"),
        app(TransferRunSheet::class)->rows($lodge['property'], CarbonImmutable::parse($date), true),
    );
}

test('a package journey over two lodges: each lodge drives its own part, the partner posts no fare, and the outsourced part prints on its own manifest section', function () {
    $world = packageTransferWorld();
    [$sepilok, $kinabatangan] = [$world['sepilok'], $world['kinabatangan']];
    $set = app(SetTransportLeg::class);

    $this->actingAs($sepilok['owner'])
        ->get(route('reservations.transport', [$sepilok['property']->code, $sepilok['reservation']->id]))
        ->assertInertia(fn ($page) => $page->where('newTransferChargeType', 'included'));
    $this->actingAs($kinabatangan['owner'])
        ->get(route('reservations.transport', [$kinabatangan['property']->code, $kinabatangan['reservation']->id]))
        ->assertInertia(fn ($page) => $page->where('newTransferChargeType', null));

    expect($set($sepilok['owner'], $sepilok['unit'], roadLeg(TransportDirection::Out, TransportChargeType::Included, $sepilok['toMile32']->id, '10:00'))->isRefused())->toBeFalse()
        ->and($set($kinabatangan['owner'], $kinabatangan['unit'], roadLeg(TransportDirection::In, TransportChargeType::Included, $kinabatangan['fromMile32']->id, '11:30', handoverNote: 'Sepilok van at Mile 32, 11:30'))->isRefused())->toBeFalse()
        ->and($set($kinabatangan['owner'], $kinabatangan['unit'], roadLeg(TransportDirection::Out, TransportChargeType::Included, $kinabatangan['toSandakan']->id, '08:00'))->isRefused())->toBeFalse()
        ->and($set($kinabatangan['owner'], $kinabatangan['unit'], roadLeg(TransportDirection::Out, TransportChargeType::PerPerson, $kinabatangan['toAirport']->id, '11:00', part: 2, handoverNote: 'Sandakan Mile 4, 11:00'))->isRefused())->toBeFalse();

    $legs = UnitTransportLeg::query()->where('reservation_unit_id', $kinabatangan['unit']->id)->where('direction', 'out')->orderBy('part')->get();
    putOnVanRun($legs[0], $kinabatangan['van']->id, $kinabatangan['ali']->id);
    putOnVanRun($legs[1], null, $kinabatangan['ahSeng']->id);

    expect(sheetOf($sepilok, '2026-10-22'))->toBe(['out 1/1 Sepilok to Mile 32'])
        ->and(sheetOf($kinabatangan, '2026-10-22'))->toBe(['in 1/1 Mile 32 to Kinabatangan [Sepilok van at Mile 32, 11:30]'])
        ->and(sheetOf($kinabatangan, '2026-10-24'))->toBe(['out 1/2 Kinabatangan to Sandakan', 'out 2/2 Sandakan to KK airport [Sandakan Mile 4, 11:00]'])
        ->and(UnitAddOn::query()->where('reservation_unit_id', $sepilok['unit']->id)->exists())->toBeFalse()
        ->and(UnitAddOn::query()->where('reservation_unit_id', $kinabatangan['unit']->id)->sole()->charge_item_id)->toBe($kinabatangan['toAirport']->per_person_charge_item_id);

    setPermissionsTeamId($kinabatangan['property']->id);
    $report = ReportKey::TransferManifest->report();
    $filters = new ReportFilters(from: '2026-10-24', to: '2026-10-24');
    $rows = $report->rows($kinabatangan['property'], $filters);

    expect(array_map(fn (TransferManifestRow $row): array => [$row->part, $row->handover, $row->driver], $rows))->toBe([
        ['1 of 2', null, 'Ali'],
        ['2 of 2', 'Sandakan Mile 4, 11:00', 'Ah Seng (Kina Tours)'],
    ])
        ->and(array_map(fn ($section): string => $section->title, $report->sections($rows, $filters)))->toBe(['Lodge van · Ali', 'Vehicle not set · Ah Seng (Kina Tours)'])
        ->and($report->rows($kinabatangan['property'], $filters, [$legs[1]->id])[0]->part)->toBe('2 of 2');
});
