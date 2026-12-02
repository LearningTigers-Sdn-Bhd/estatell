<?php

use App\Actions\Reservations\UpdateBookingSource;
use App\Actions\UnitOwners\AssignRoomOwner;
use App\Enums\BookingSourceType;
use App\Enums\PermissionEnum;
use App\Features\UnitOwners;
use App\Models\BookingSource;
use App\Models\OwnerStatement;
use App\Models\PropertyCost;
use App\Models\Room;
use App\Models\User;
use App\Services\OwnerStatements\OwnerStatements;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

test('PostgreSQL rejects invalid owner statement foundation records', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $statement = issueStatementFor($owner, '2026-09');
    $source = BookingSource::factory()->for($property)->create();

    expect(fn () => DB::transaction(fn () => setOwnerShare($property, $room, '100.01')))
        ->toThrow(QueryException::class, 'room_owner_contracts_owner_share_percent_check')
        ->and(fn () => DB::transaction(fn () => $source->update(['ota_commission_percent' => '15.00'])))
        ->toThrow(QueryException::class, 'booking_sources_ota_commission_type_check')
        ->and(fn () => DB::transaction(fn () => issueStatementFor($owner, '2026-09', ['revision' => 2])))
        ->toThrow(QueryException::class, 'owner_statements_issued_month_unique')
        ->and(fn () => DB::transaction(fn () => $statement->update(['month' => '2026-09-02'])))
        ->toThrow(QueryException::class, 'owner_statements_month_check');
});

test('a new ownership uses the property default and an unused source can still change to Direct', function () {
    $property = statementProperty();
    $property->settings()->firstOrFail()->update(['owner_default_share_percent' => '62.50']);
    $actor = User::factory()->for($property)->create();
    $room = Room::factory()->for($property)->for($property->roomTypes()->firstOrFail())->create();

    $result = app(AssignRoomOwner::class)($actor, $property, makeUnitOwner($property), $room, '2026-09-01');
    expect($result->contract?->owner_share_percent)->toBe('62.50');

    $source = makeOtaSource($property, '15.00');
    expect(app(UpdateBookingSource::class)($actor, $source, ['type' => BookingSourceType::Direct]))->toBeTrue()
        ->and($source->refresh()->ota_commission_percent)->toBe('0.00');
});

test('only active costs whose recurrence covers the month apply', function () {
    $property = statementProperty();
    $once = makePropertyCost($property, ['starts_on' => '2027-05-31']);
    $ongoing = PropertyCost::factory()->for($property)->monthly()->create(['starts_on' => '2027-01-01']);
    $endsInMay = PropertyCost::factory()->for($property)->monthly()->create(['starts_on' => '2027-01-01', 'ends_on' => '2027-05-01']);
    PropertyCost::factory()->for($property)->monthly()->create(['starts_on' => '2027-01-01', 'ends_on' => '2027-04-30']);
    PropertyCost::factory()->for($property)->monthly()->archived()->create();
    makePropertyCost($property, ['starts_on' => '2027-04-30']);
    makePropertyCost($property, ['starts_on' => '2027-06-01']);

    $costs = $property->propertyCosts()->appliesToMonth(CarbonImmutable::parse('2027-05-15'))->orderBy('id')->get();

    expect($costs->modelKeys())->toBe([$once->id, $ongoing->id, $endsInMay->id]);
});

test('the owner reader returns issued revisions for the scoped owner and omits the operator amount', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    OwnerStatement::factory()->for($owner)->superseded()->create(['month' => '2026-09-01']);
    $latest = issueStatementFor($owner, '2026-09', ['revision' => 2]);
    $older = issueStatementFor($owner, '2026-08');
    issueStatementFor(makeUnitOwner($property), '2026-07');

    $reader = OwnerStatements::forScope(UnitOwnerScope::forOwner($owner));
    $statement = $reader->find(CarbonImmutable::parse('2026-09-15'));

    expect($reader->list()->modelKeys())->toBe([$latest->id, $older->id])
        ->and($statement?->revision)->toBe(2)
        ->and($statement?->getAttributes())->not->toHaveKey('operator_amount')
        ->and($reader->find(CarbonImmutable::parse('2026-07-01')))->toBeNull();
});

test('owner statement route stubs return 501 when enabled and 404 when disabled', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $cost = makePropertyCost($property);
    $source = makeOtaSource($property, '15.00');
    $contract = $room->ownerContracts()->sole();
    $staff = User::factory()->for($property)->withPermissions([
        PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage, PermissionEnum::SettingsManage,
    ])->create();
    $login = unitOwnerLogin($owner);
    $propertyParams = ['property' => $property->code];
    $monthParams = [...$propertyParams, 'month' => '2026-09'];
    $ownerParams = [...$monthParams, 'unitOwner' => $owner];
    $costParams = [...$propertyParams, 'propertyCost' => $cost];

    $staffRoutes = [
        ['GET', 'finance.owner-statements.index', $propertyParams],
        ['POST', 'finance.owner-statements.issue-all', $monthParams],
        ['GET', 'finance.owner-statements.show', $ownerParams],
        ['POST', 'finance.owner-statements.issue', $ownerParams],
        ['GET', 'finance.owner-statements.pdf', $ownerParams],
        ['GET', 'finance.property-costs.index', $propertyParams],
        ['POST', 'finance.property-costs.store', $propertyParams],
        ['PUT', 'finance.property-costs.update', $costParams],
        ['POST', 'finance.property-costs.stop', $costParams],
        ['DELETE', 'finance.property-costs.destroy', $costParams],
        ['PUT', 'settings.unit-owners.statements.update', $propertyParams],
        ['PUT', 'settings.unit-owners.ota-commission.update', [...$propertyParams, 'bookingSource' => $source]],
        ['PUT', 'settings.unit-owners.units.share', [...$propertyParams, 'unitOwner' => $owner, 'contract' => $contract]],
    ];
    $ownerRoutes = [
        ['GET', 'owner.statements', $propertyParams],
        ['GET', 'owner.statement', $monthParams],
        ['GET', 'owner.statement.pdf', $monthParams],
    ];

    foreach ([true, false] as $enabled) {
        Feature::for($property)->activate(UnitOwners::class, $enabled);
        $status = $enabled ? 501 : 404;

        foreach ([[$staff, $staffRoutes], [$login, $ownerRoutes]] as [$user, $routes]) {
            $this->actingAs($user);

            foreach ($routes as [$method, $name, $params]) {
                $this->call($method, route($name, $params))->assertStatus($status);
            }
        }
    }
});
