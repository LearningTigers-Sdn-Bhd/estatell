<?php

use App\Enums\CompanyAccess;
use App\Enums\PermissionEnum;
use App\Models\Company;
use App\Models\Facility;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\User;
use App\Services\Packages\TourOptions;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/TourSetup.php';

/**
 * `tourSetup()` with a second tour, "TK07 agent", that only the agent Borneo Dream may book at the desk.
 *
 * @return array<string, mixed>
 */
function agentTourSetup(): array
{
    $setup = tourSetup();
    $agent = Company::factory()->for($setup['property'])->create(['name' => 'Borneo Dream']);
    $agentPlan = RatePlan::factory()->for($setup['property'])->package(nights: 0)->create(['name' => 'TK07 agent', 'tour_facility_id' => $setup['boat']->id, 'company_access' => CompanyAccess::Selected]);
    $agentPlan->companies()->attach($agent, ['at_desk' => true, 'in_portal' => false]);

    return [...$setup, 'agent' => $agent, 'agentPlan' => $agentPlan];
}

test('an event is offered the tours its payer may book', function () {
    $setup = agentTourSetup();
    $tours = fn () => $this->actingAs($setup['owner'])->getJson(route('facility-bookings.owners.event', [$setup['property']->code, $setup['event']]))->assertOk()->json('tours.*.id');

    expect($tours())->toBe([$setup['plan']->id]);

    $setup['event']->forceFill(['payer_guest_id' => null, 'payer_company_id' => $setup['agent']->id])->save();

    expect($tours())->toEqualCanonicalizing([$setup['plan']->id, $setup['agentPlan']->id]);
});

test('a walk-in is offered the tours of the agent picked, and the companies that can pay', function () {
    $setup = agentTourSetup();
    $other = Company::factory()->for($setup['property'])->create(['name' => 'Sepilok Tours']);
    $ask = fn (array $query = []) => $this->actingAs($setup['owner'])->getJson(route('facility-bookings.owners.walk-in', [$setup['property']->code, ...$query]))->assertOk();

    expect($ask()->json('tours.*.id'))->toBe([$setup['plan']->id])
        ->and($ask()->json('companies.*.id'))->toBe([$setup['agent']->id, $other->id])
        ->and($ask(['company_id' => $other->id])->json('tours.*.id'))->toBe([$setup['plan']->id])
        ->and($ask(['company_id' => $setup['agent']->id])->json('tours.*.id'))->toEqualCanonicalizing([$setup['plan']->id, $setup['agentPlan']->id]);
});

test('staff without company.view get no companies and cannot ask for the tours of one', function () {
    $setup = agentTourSetup();
    $staff = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FacilitiesBook, PermissionEnum::EventsManage, PermissionEnum::GuestsManage])->create();
    $code = $setup['property']->code;

    $this->actingAs($staff)->getJson(route('facility-bookings.owners.walk-in', $code))->assertOk()->assertJsonPath('companies', []);
    $this->actingAs($staff)->getJson(route('facility-bookings.owners.walk-in', [$code, 'company_id' => $setup['agent']->id]))->assertJsonValidationErrorFor('company_id');
});

test('the tours of an event need events.view and an event of the property', function () {
    $setup = tourSetup();
    $code = $setup['property']->code;
    [$foreign] = makeEvent(Property::factory()->live()->create(), $setup['owner']);

    $this->actingAs($setup['owner'])->getJson(route('facility-bookings.owners.event', [$code, $foreign]))->assertNotFound();
    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FacilitiesBook])->create())
        ->getJson(route('facility-bookings.owners.event', [$code, $setup['event']]))
        ->assertForbidden();
});

test('only facilities with an active tour offer Day tour', function (string $case, bool $offered) {
    $setup = tourSetup();
    Facility::factory()->for($setup['property'])->create();

    match ($case) {
        'active tour' => null,
        'agent tour' => $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save(),
        'archived tour' => $setup['plan']->forceFill(['archived_at' => now()])->save(),
        'facility turned off' => $setup['boat']->update(['active' => false]),
    };

    expect(app(TourOptions::class)->facilityIds($setup['property']))->toBe($offered ? [$setup['boat']->id] : []);
})->with([
    ['active tour', true],
    ['agent tour', true],
    ['archived tour', false],
    ['facility turned off', false],
]);

test('the Activity Calendar and the Timeline send the tour facilities to staff with facilities.book', function (string $route) {
    $setup = tourSetup();
    $clerk = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create();

    $this->actingAs($setup['owner'])->get(route($route, $setup['property']->code))
        ->assertInertia(fn (Assert $page) => $page->where('tourFacilityIds', [$setup['boat']->id]));
    $this->actingAs($clerk)->get(route($route, $setup['property']->code))
        ->assertInertia(fn (Assert $page) => $page->where('tourFacilityIds', []));
})->with(['activities.index', 'front-desk.timeline']);
