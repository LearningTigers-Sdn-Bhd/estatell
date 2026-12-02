<?php

use App\Enums\OwnerRevenueBase;
use App\Enums\PermissionEnum;
use App\Features\UnitOwners;
use App\Models\BusinessDate;
use App\Models\OwnerStatement;
use App\Models\User;
use App\Services\OwnerStatements\OwnerStatementFigures;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = statementProperty();
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-04']);
    $this->owner = makeUnitOwner($this->property);
    $this->room = makeOwnedRoom($this->property, $this->owner, 'A-1', '2026-09-01');
    $this->index = route('finance.owner-statements.index', ['property' => $this->property]);
    $this->show = route('finance.owner-statements.show', ['property' => $this->property, 'unitOwner' => $this->owner, 'month' => '2026-09']);
    $this->all = route('finance.owner-statements.issue-all', ['property' => $this->property, 'month' => '2026-09']);
});

test('view and manage grant independent access to the owner statement routes', function (array $permissions, int $readStatus, int $writeStatus) {
    fakeCalculator([new OwnerStatementFigures(CarbonImmutable::parse('2026-09-01'), OwnerRevenueBase::BeforeOta, [], '0.00', '0.00', '0.00', '0.00', '0.00')]);
    $staff = User::factory()->for($this->property)->withPermissions($permissions)->create();

    $this->actingAs($staff)->get($this->index)->assertStatus($readStatus);
    $this->get($this->show)->assertStatus($readStatus);
    $this->post($this->show, ['revision' => 0])->assertStatus($writeStatus);
    $this->post($this->all)->assertStatus($writeStatus);
})->with([
    'view only' => [[PermissionEnum::OwnerStatementsView], 200, 403],
    'manage only' => [[PermissionEnum::OwnerStatementsManage], 403, 302],
    'neither' => [[], 403, 403],
    'both' => [[PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage], 200, 302],
]);

test('staff statement routes return 404 with the feature off or a foreign owner', function () {
    $staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage])->create();
    $foreign = makeUnitOwner(statementProperty());
    $foreignUrl = route('finance.owner-statements.show', ['property' => $this->property, 'unitOwner' => $foreign, 'month' => '2026-09']);

    $this->actingAs($staff)->get($foreignUrl)->assertNotFound();
    $this->post($foreignUrl, ['revision' => 0])->assertNotFound();
    $this->get($foreignUrl.'/pdf')->assertNotFound();

    Feature::for($this->property)->deactivate(UnitOwners::class);

    $this->get($this->index)->assertNotFound();
    $this->get($this->show)->assertNotFound();
    $this->post($this->show, ['revision' => 0])->assertNotFound();
    $this->post($this->all)->assertNotFound();
    $this->get($this->show.'/pdf')->assertNotFound();
});

test('the index scopes owners and Confirmed nights to the selected month and shows current totals', function () {
    $staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();
    $foreignProperty = statementProperty();
    $foreignRoom = makeOwnedRoom($foreignProperty, makeUnitOwner($foreignProperty), 'B-1');
    makeUnitOwner($this->property);
    bookRoomNights($this->room, '2026-09-01', '2026-09-03');
    bookRoomNights($foreignRoom, '2026-09-01', '2026-09-02');
    bookRoomNights($this->room, '2026-10-01', '2026-10-02');
    $cost = makePropertyCost($this->property, ['starts_on' => '2026-09-01']);
    fakeCalculator([
        new OwnerStatementFigures(CarbonImmutable::parse('2026-09-01'), OwnerRevenueBase::BeforeOta, [], '400.00', $cost->amount, '100.00', '70.00', '30.00'),
        new OwnerStatementFigures(CarbonImmutable::parse('2026-10-01'), OwnerRevenueBase::BeforeOta, [], '0.00', '0.00', '0.00', '0.00', '0.00'),
    ]);

    $this->actingAs($staff)->get($this->index)->assertInertia(fn (Assert $page) => $page
        ->component('finance/owner-statements/index')->where('month', '2026-09')->has('months', 2)
        ->has('rows', 1)->where('rows.0.units', ['A-1'])->where('rows.0.status', 'not_issued')
        ->where('totals.operatorAmount', '30.00')->where('unconfirmedNights', 2)->where('costCount', 1)
        ->where('canManage', false));
    $this->get($this->index.'?month=2026-10')->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.status', 'in_progress')->where('unconfirmedNights', 0)->where('costCount', 0));
    $this->get($this->index.'?month=2026-08')->assertNotFound();
    $this->get($this->index.'?month=2026-11')->assertNotFound();
    $this->get($this->index.'?month=2026-13')->assertNotFound();
    $this->get($this->index.'?month=')->assertNotFound();
});

test('the default month has an empty state when the first ownership is in the future', function () {
    $staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();
    $this->room->ownerContracts()->sole()->update(['starts_on' => '2026-11-01']);

    $this->actingAs($staff)->get($this->index)->assertInertia(fn (Assert $page) => $page
        ->where('month', '2026-09')->where('defaultMonth', '2026-09')
        ->has('rows', 0)->has('months', 1)->where('months.0.value', '2026-09'));
    $this->get($this->index.'?month=2026-10')->assertNotFound();
});

test('edited costs mark the issued snapshot out of date until a new revision is issued', function () {
    $staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage])->create();
    $cost = makePropertyCost($this->property, ['starts_on' => '2026-09-01', 'amount' => '230.00']);
    $original = issueStatementFor($this->owner, '2026-09');
    $cost->update(['amount' => '300.00']);
    fakeCalculator([new OwnerStatementFigures(CarbonImmutable::parse('2026-09-01'), OwnerRevenueBase::BeforeOta, [], '4000.00', $cost->amount, '3700.00', '2590.00', '1110.00')]);

    $this->actingAs($staff)->get($this->index)->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.status', 'out_of_date')->where('rows.0.costs', '300.00'));
    $this->get($this->show)->assertInertia(fn (Assert $page) => $page
        ->component('finance/owner-statements/show')->where('statement.isDraft', false)
        ->where('statement.totals.costs', '230.00')->where('statement.lines.0.operatorAmount', '1131.00')
        ->where('statement.differences.costs', '70.00')->where('statement.differences.ownerAmount', '-49.00'));
    $this->from($this->show)->post($this->show, ['revision' => 1])->assertInertiaFlash('toast.type', 'success');
    $this->get($this->show)->assertInertia(fn (Assert $page) => $page
        ->where('statement.status', 'issued')->where('statement.totals.costs', '300.00')
        ->where('statement.differences', null)->where('latestRevision', 2)
        ->where('statement.revisions.0.issuedBy', $staff->name)->where('statement.revisions.1.status', 'superseded'));
    $this->get($this->show.'?revision=1')->assertInertia(fn (Assert $page) => $page
        ->where('statement.totals.costs', '230.00')->where('selectedRevision', 1)->where('latestRevision', 2));
    $this->get($this->show.'?revision=3')->assertNotFound();

    expect($original->refresh()->snapshot['totals']['costs'])->toBe('230.00')
        ->and(OwnerStatement::query()->where('property_id', $this->property->id)->issued()->sole()->revision)->toBe(2);
});
