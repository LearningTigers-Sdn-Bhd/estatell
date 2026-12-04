<?php

use App\Enums\OwnerRevenueBase;
use App\Enums\OwnerStatementStatus;
use App\Features\UnitOwners;
use App\Models\BusinessDate;
use App\Models\OwnerStatement;
use App\Models\Partner;
use App\Models\User;
use App\Services\OwnerStatements\OwnerStatementCalculator;
use App\Services\OwnerStatements\OwnerStatementFigures;
use App\Services\OwnerStatements\OwnerStatementLineFigures;
use App\Services\OwnerStatements\OwnerStatementPdf;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\mock;
use function Pest\Laravel\withoutVite;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

beforeEach(fn () => withoutVite());

test('the list shows only the latest issued statement per month for the signed-in owner', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $other = makeUnitOwner($property, ['name' => 'Private Other Owner']);
    issueStatementFor($owner, '2026-08');
    OwnerStatement::factory()->for($owner)->superseded()->create(['month' => '2026-09-01']);
    issueStatementFor($owner, '2026-09', ['revision' => 2, 'owner_amount' => '-25.00']);
    OwnerStatement::factory()->for($owner)->superseded()->create(['month' => '2026-07-01']);
    issueStatementFor($other, '2026-06');

    actingAs(unitOwnerLogin($owner));
    get(route('owner.statements', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/statements')
            ->where('propertyName', $property->name)
            ->where('propertyCode', $property->code)
            ->where('currency.code', 'MYR')
            ->has('statements', 2)
            ->where('statements.0', [
                'month' => '2026-09',
                'label' => 'September 2026',
                'ownerAmount' => '-25.00',
                'units' => ['A-1'],
                'issuedAt' => '2026-10-14T12:00:00+00:00',
                'revised' => true,
                'payment' => null,
            ])
            ->where('statements.1.month', '2026-08')
            ->where('statements.1.revised', false))
        ->assertDontSee('Private Other Owner')
        ->assertDontSee('operator_amount');

    actingAs(unitOwnerLogin($other));
    get(route('owner.statements', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->has('statements', 1)
            ->where('statements.0.month', '2026-06'));
});

test('a reissue shows the revised snapshot using only owner-visible fields', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $original = issueStatementFor($owner, '2026-09');
    $url = route('owner.statement', ['property' => $property, 'month' => '2026-09']);

    actingAs(unitOwnerLogin($owner));
    get($url)->assertInertia(fn (Assert $page) => $page->where('statement.revised', false));

    $original->update(['status' => OwnerStatementStatus::Superseded, 'superseded_at' => now()]);
    $snapshot = $original->snapshot;
    $snapshot['property']['name'] = 'Issued Property Name';
    $snapshot['owner']['name'] = 'Issued Owner Name';
    $snapshot['currency'] = 'USD';
    $snapshot['revenue_base'] = 'after_ota';
    $snapshot['owner']['other_owner'] = 'Private Other Owner';
    $snapshot['lines'][0]['guest_name'] = 'Private Guest Name';
    $snapshot['lines'][0]['reservation_code'] = 'PRIVATE-RESERVATION';
    $snapshot['lines'][0]['costs'][0]['pool'] = 'Private Other Unit Cost';
    $snapshot['totals']['operator_amount'] = '555.00';
    issueStatementFor($owner, '2026-09', [
        'revision' => 2,
        'snapshot' => $snapshot,
        'owner_amount' => '1.00',
        'issued_at' => '2026-10-14 13:00:00',
    ]);

    get($url)
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/statement')
            ->where('currency.code', 'USD')
            ->where('statement', [
                'propertyName' => 'Issued Property Name',
                'ownerName' => 'Issued Owner Name',
                'month' => '2026-09',
                'monthLabel' => 'September 2026',
                'revenueBaseLabel' => 'After OTA commission',
                'lines' => [[
                    'roomNumber' => 'A-1',
                    'roomTypeName' => '2BR Suite',
                    'ownedFrom' => '2026-09-01',
                    'ownedTo' => '2026-09-30',
                    'nights' => 20,
                    'revenue' => '4000.00',
                    'costs' => [
                        ['name' => 'Cleaning supplies', 'category' => 'supplies', 'amount' => '30.00'],
                        ['name' => 'Utilities', 'category' => 'utilities', 'amount' => '200.00'],
                    ],
                    'costsTotal' => '230.00',
                    'net' => '3770.00',
                    'sharePercent' => '70.00',
                    'ownerAmount' => '2639.00',
                    'bookings' => null,
                ]],
                'totals' => [
                    'revenue' => '4000.00',
                    'costs' => '230.00',
                    'net' => '3770.00',
                    'ownerAmount' => '2639.00',
                    'ownerRevenue' => '2800.00',
                    'ownerCosts' => '161.00',
                    'hostCosts' => '69.00',
                ],
                'expenses' => [
                    ['category' => 'cleaning', 'label' => 'Cleaning', 'amount' => '0.00'],
                    ['category' => 'laundry', 'label' => 'Laundry', 'amount' => '0.00'],
                    ['category' => 'electricity', 'label' => 'Electricity', 'amount' => '0.00'],
                    ['category' => 'water', 'label' => 'Water', 'amount' => '0.00'],
                    ['category' => 'internet', 'label' => 'Internet', 'amount' => '0.00'],
                    ['category' => 'service', 'label' => 'Service', 'amount' => '0.00'],
                    ['category' => 'check_in', 'label' => 'Check-in', 'amount' => '0.00'],
                    ['category' => 'check_out', 'label' => 'Check-out', 'amount' => '0.00'],
                    ['category' => 'utilities', 'label' => 'Utilities', 'amount' => '200.00'],
                    ['category' => 'supplies', 'label' => 'Supplies', 'amount' => '30.00'],
                ],
                'perUnitNet' => null,
                'reservations' => null,
                'issuedAt' => '2026-10-14T13:00:00+00:00',
                'revised' => true,
            ]))
        ->assertDontSee('operator_amount')
        ->assertDontSee('Private Other Owner')
        ->assertDontSee('Private Guest Name')
        ->assertDontSee('PRIVATE-RESERVATION')
        ->assertDontSee('Private Other Unit Cost');
});

test('the detail and PDF return 404 for invalid or unavailable statement months', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    OwnerStatement::factory()->for($owner)->superseded()->create(['month' => '2026-09-01']);
    issueStatementFor(makeUnitOwner($property), '2026-08');
    $otherProperty = statementProperty();
    issueStatementFor(makeUnitOwner($otherProperty), '2026-09');
    actingAs(unitOwnerLogin($owner));

    get(route('owner.statements', $otherProperty))->assertNotFound();
    foreach (['owner.statement', 'owner.statement.pdf'] as $name) {
        foreach (['2026-07', '2026-08', '2026-09', '2026-13', '2026-00', '0000-01', 'not-a-month'] as $month) {
            get(route($name, ['property' => $property, 'month' => $month]))->assertNotFound();
        }
        get(route($name, ['property' => $otherProperty, 'month' => '2026-09']))->assertNotFound();
    }
});

test('statement routes refuse access without an active owner link', function (string $case) {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    issueStatementFor($owner, '2026-09');

    $actor = match ($case) {
        'staff' => User::factory()->owner()->for($property)->create(),
        'admin' => User::factory()->admin()->create(),
        'partner' => User::factory()->partner(Partner::factory()->create())->create(),
        'company' => User::factory()->companyUser()->create(),
        'pending' => unitOwnerLogin($owner, active: false),
        default => unitOwnerLogin($owner),
    };
    match ($case) {
        'revoked' => $actor->unitOwnerLinks()->update(['status' => 'revoked', 'revoked_at' => now()]),
        'archived' => $owner->forceFill(['archived_at' => now()])->save(),
        'feature disabled' => Feature::for($property)->deactivate(UnitOwners::class),
        default => null,
    };

    actingAs($actor);
    get(route('owner.statements', $property))->assertNotFound();
    foreach (['owner.statement', 'owner.statement.pdf'] as $name) {
        get(route($name, ['property' => $property, 'month' => '2026-09']))->assertNotFound();
    }
})->with(['staff', 'admin', 'partner', 'company', 'pending', 'revoked', 'archived', 'feature disabled']);

test('the PDF route downloads the latest scoped statement and applies its rate limit', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    OwnerStatement::factory()->for($owner)->superseded()->create(['month' => '2026-09-01']);
    $latest = issueStatementFor($owner, '2026-09', ['revision' => 2]);
    issueStatementFor(makeUnitOwner($property, ['name' => 'Private Other Owner']), '2026-09');
    mock(OwnerStatementPdf::class)
        ->shouldReceive('render')
        ->once()
        ->withArgs(fn (OwnerStatement $statement): bool => $statement->id === $latest->id
            && ! array_key_exists('operator_amount', $statement->getAttributes()))
        ->andReturn('%PDF-1.4');

    actingAs(unitOwnerLogin($owner));
    get(route('owner.statement.pdf', ['property' => $property, 'month' => '2026-09']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('owner-statement-2026-09.pdf')
        ->assertHeader('X-RateLimit-Limit', '30')
        ->assertContent('%PDF-1.4');
});

test('the forecast uses the owner scope and starts with the business month only when amounts are visible', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    makeOwnedRoom($property, makeUnitOwner($property), 'A-2');
    BusinessDate::factory()->for($property)->create(['date' => '2026-09-30']);
    issueStatementFor($owner, '2026-08');
    $month = CarbonImmutable::parse('2026-09-01');
    $line = new OwnerStatementLineFigures($room, $month, $month->endOfMonth(), 4, '100.00', [], '30.00', '70.00', '70.00', '49.00', 1);
    fakeCalculator([
        new OwnerStatementFigures($month, OwnerRevenueBase::BeforeOta, [$line], '100.00', '30.00', '70.00', '49.00', '21.00'),
        new OwnerStatementFigures($month->addMonth(), OwnerRevenueBase::BeforeOta, [], '0.00', '10.00', '-10.00', '-7.00', '-3.00'),
    ]);
    $fake = app(OwnerStatementCalculator::class);
    mock(OwnerStatementCalculator::class)
        ->shouldReceive('forecast')
        ->once()
        ->withArgs(fn (UnitOwnerScope $scope, CarbonImmutable $from, int $months): bool => $scope->owner()->id === $owner->id
            && $scope->propertyId() === $property->id
            && $scope->roomIds() === [$room->id]
            && $from->equalTo($month)
            && $months === 12)
        ->andReturnUsing($fake->forecast(...));

    actingAs(unitOwnerLogin($owner));
    $url = route('owner.statements', $property);
    $property->settings()->update(['unit_owner_show_amounts' => false]);
    get($url)->assertInertia(fn (Assert $page) => $page
        ->where('forecast', null)
        ->where('statements.0.ownerAmount', '2639.00'));

    $property->settings()->update(['unit_owner_show_amounts' => true]);
    get($url)->assertInertia(fn (Assert $page) => $page
        ->where('forecast', [
            ['month' => '2026-09', 'label' => 'September 2026', 'nights' => 4, 'revenue' => '100.00', 'costs' => '30.00', 'ownerAmount' => '49.00'],
            ['month' => '2026-10', 'label' => 'October 2026', 'nights' => 0, 'revenue' => '0.00', 'costs' => '10.00', 'ownerAmount' => '-7.00'],
        ]));
});
