<?php

use App\Actions\OwnerStatements\IssueOwnerStatement;
use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\OwnerRevenueBase;
use App\Enums\PermissionEnum;
use App\Enums\PropertyCostCategory;
use App\Models\BusinessDate;
use App\Models\OwnerStatement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

/**
 * The worked example of docs/37-owner-statements/02-calculation.md, from bookings to the owner's page, with the real
 * calculator, the real issue Action and the real PDF.
 */
function endToEndWorld(OwnerRevenueBase $base): array
{
    test()->withoutVite();
    $property = statementProperty();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-03']);
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => $base]);
    $owner = makeUnitOwner($property, ['name' => 'Aisha Rahman']);
    $room = makeOwnedRoom($property, $owner, 'A-1', '2026-01-01');
    $other = makeUnitOwner($property, ['name' => 'Zainal Other']);

    for ($number = 2; $number <= 10; $number++) {
        bookRoomNights(makeOwnedRoom($property, $other, 'A-'.$number, '2026-01-01'), '2026-05-01', '2026-05-16');
    }

    $direct = bookRoomNights($room, '2026-05-01', '2026-05-11');
    $direct->nights()->update(['amount' => '200.00', 'base_amount' => '200.00']);
    $ota = makeOtaSource($property, '15.00');
    $airbnb = bookRoomNights($room, '2026-05-11', '2026-05-21');
    $airbnb->nights()->update(['amount' => '200.00', 'base_amount' => '200.00']);
    $airbnb->reservation()->update(['booking_source_id' => $ota->id]);

    makePropertyCost($property, ['starts_on' => '2026-05-10']);
    makePropertyCost($property, [
        'name' => 'Utilities', 'category' => PropertyCostCategory::Utilities->value, 'amount' => '1550.00',
        'recurrence' => CostRecurrence::Monthly, 'starts_on' => '2026-01-01', 'allocation' => CostAllocation::ByNights,
    ]);

    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage])->create();

    return [$property, $owner, $other, $staff];
}

test('before OTA: the owner gets 2,639.00 from booking to page and PDF', function () {
    [$property, $owner, $other, $staff] = endToEndWorld(OwnerRevenueBase::BeforeOta);

    $result = app(IssueOwnerStatement::class)($staff, $property, $owner, CarbonImmutable::parse('2026-05-01'), 0);
    expect($result->refusal)->toBeNull();

    $statement = OwnerStatement::query()->sole();
    expect([$statement->total_revenue, $statement->total_costs, $statement->owner_amount, $statement->operator_amount])
        ->toBe(['4000.00', '230.00', '2639.00', '1131.00'])
        ->and(json_encode($statement->snapshot))->not->toContain('operator')->not->toContain('Zainal');

    $this->actingAs(unitOwnerLogin($owner))
        ->get(route('owner.statement', ['property' => $property->code, 'month' => '2026-05']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/statement')
            ->where('statement.totals.ownerAmount', '2639.00')
            ->where('statement.totals.revenue', '4000.00'))
        ->assertDontSee('operator', false)
        ->assertDontSee('Zainal', false);

    $pdf = $this->get(route('owner.statement.pdf', ['property' => $property->code, 'month' => '2026-05']));
    $pdf->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('pdf')
        ->and(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue();
});

test('after OTA: the owner gets 2,429.00', function () {
    [$property, $owner, , $staff] = endToEndWorld(OwnerRevenueBase::AfterOta);

    app(IssueOwnerStatement::class)($staff, $property, $owner, CarbonImmutable::parse('2026-05-01'), 0);

    $statement = OwnerStatement::query()->sole();
    expect([$statement->total_revenue, $statement->owner_amount, $statement->operator_amount])
        ->toBe(['3700.00', '2429.00', '1041.00']);
});

test('a cost edit after issue makes the statement out of date and a reissue is revision 2', function () {
    [$property, $owner, , $staff] = endToEndWorld(OwnerRevenueBase::BeforeOta);
    app(IssueOwnerStatement::class)($staff, $property, $owner, CarbonImmutable::parse('2026-05-01'), 0);

    makePropertyCost($property, ['name' => 'Repair', 'amount' => '1000.00', 'starts_on' => '2026-05-20']);

    $this->actingAs($staff)
        ->get(route('finance.owner-statements.show', ['property' => $property->code, 'unitOwner' => $owner->id, 'month' => '2026-05']))
        ->assertInertia(fn (Assert $page) => $page->where('statement.outOfDate', true));

    app(IssueOwnerStatement::class)($staff, $property, $owner, CarbonImmutable::parse('2026-05-01'), 1);

    expect(OwnerStatement::query()->where('status', 'issued')->sole()->revision)->toBe(2)
        ->and(OwnerStatement::query()->where('status', 'superseded')->count())->toBe(1);
});

test('a Chinese owner name prints in the PDF with a Chinese font', function () {
    [$property, $owner, , $staff] = endToEndWorld(OwnerRevenueBase::BeforeOta);
    $owner->update(['name' => '陈美玲']);
    app(IssueOwnerStatement::class)($staff, $property, $owner, CarbonImmutable::parse('2026-05-01'), 0);

    $pdf = $this->actingAs(unitOwnerLogin($owner))
        ->get(route('owner.statement.pdf', ['property' => $property->code, 'month' => '2026-05']));

    $pdf->assertOk();
    expect($pdf->getContent())->toContain('NotoSansSC');
});
