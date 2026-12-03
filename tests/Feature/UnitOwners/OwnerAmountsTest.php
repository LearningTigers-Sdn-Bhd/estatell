<?php

use App\Enums\SystemTransactionCode;
use App\Models\BusinessDate;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\OwnerDashboardStats;
use App\Services\UnitOwners\OwnerSummary;
use App\Services\UnitOwners\UnitOwnerScope;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

test('room revenue is absent by default and uses exact room-night amounts when enabled', function () {
    $property = unitOwnerProperty();
    BusinessDate::factory()->for($property)->create();
    $unitOwner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $unitOwner, '101');
    $otherRoom = makeOwnedRoom($property, makeUnitOwner($property), '102');
    $stay = bookRoomNights($room, '2026-10-14', '2026-10-16');
    $stay->nights()->update(['base_amount' => '0.10', 'amount' => '0.10']);
    $stay->nights()->where('date', '2026-10-15')->update(['base_amount' => '0.20', 'amount' => '0.20']);
    bookRoomNights($otherRoom, '2026-10-14', '2026-10-16');
    $folio = Folio::factory()->for($property)->forUnit($stay)->create(['reservation_id' => $stay->reservation_id]);
    $tax = TransactionCode::factory()->for($property)->system(SystemTransactionCode::SstTax)->create();
    FolioLine::factory()->for($folio)->for($tax)->create([
        'kind' => $tax->kind,
        'description' => 'Service tax',
        'unit_amount' => '0.08',
        'amount' => '0.08',
        'posting_date' => '2026-10-14',
        'source_type' => UnitNight::class,
        'source_id' => $stay->nights()->where('date', '2026-10-14')->firstOrFail()->id,
    ]);

    $scope = UnitOwnerScope::forOwner($unitOwner);
    $today = app(CurrentBusinessDate::class)->date($property);
    assert($today !== null);
    $dashboard = app(OwnerDashboardStats::class);
    actingAs(unitOwnerLogin($unitOwner));

    $months = app(OwnerSummary::class)->year($scope, 2026);
    $stats = $dashboard->for($scope, $today, false);
    expect($months[9]->amount)->toBeNull()
        ->and($stats->amountThisMonth)->toBeNull()
        ->and($stats->toArray())->not->toHaveKey('amountThisMonth');

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        get(route('owner.summary', $property))->assertInertia(fn (Assert $page) => $page
            ->where('showAmounts', false)
            ->missing('months.9.amount')
            ->where('revenueNote', null));

        $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));
    } finally {
        DB::disableQueryLog();
    }
    expect($queries)->not->toContain('unit_nights.amount');

    $property->settings()->update(['unit_owner_show_amounts' => true]);

    get(route('owner.summary', $property))->assertInertia(fn (Assert $page) => $page
        ->where('showAmounts', true)
        ->where('months.9.amount', '0.30')
        ->where('months.10.amount', '0.00')
        ->where('revenueNote', 'Room revenue is shown before tax, OTA commission and the operator’s share. These figures do not represent a payout.'));
    expect($dashboard->for($scope, $today, true)->toArray())->toHaveKey('amountThisMonth', '0.30');
});
