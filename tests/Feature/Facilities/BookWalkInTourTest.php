<?php

use App\Enums\CompanyAccess;
use App\Enums\EventStatus;
use App\Enums\PermissionEnum;
use App\Features\Facilities;
use App\Models\Company;
use App\Models\Event;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TourSetup.php';

/**
 * TK07 on 21 Oct 2026, 16:00–19:00, for 2 adults and a child of 8: 3 paying guests, 344 × 2 + 275 = 963.00.
 *
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function walkInTourPayload(array $setup, array $overrides = []): array
{
    return [
        'guest' => ['full_name' => 'Tan Mei Ling', 'phone' => '012-345 6789'],
        'rate_plan_id' => $setup['plan']->id,
        'tour_date' => '2026-10-21',
        'starts_at' => '16:00',
        'ends_at' => '19:00',
        'adults' => 2,
        'child_ages' => [8],
        ...$overrides,
    ];
}

test('a walk-in tour makes a guest, a Confirmed non-room reservation on the date with its folio, and the tour', function () {
    $setup = tourSetup();
    $code = $setup['property']->code;

    $response = $this->actingAs($setup['owner'])
        ->from(route('activities.index', $code))
        ->post(route('tours.walk-in', $code), walkInTourPayload($setup))
        ->assertRedirect(route('activities.index', $code))
        ->assertSessionHasNoErrors();

    $event = Event::query()->whereKeyNot($setup['event']->id)->sole();
    $guest = Guest::query()->where('full_name', 'Tan Mei Ling')->sole();
    $booking = FacilityBooking::query()->sole();
    $response->assertInertiaFlash('toast.message', "Booked for Tan Mei Ling. Non-room reservation {$event->number}.");

    expect($event->name)->toBe('Tan Mei Ling')
        ->and($event->status)->toBe(EventStatus::Confirmed)
        ->and($event->starts_on->toDateString())->toBe('2026-10-21')
        ->and($event->ends_on->toDateString())->toBe('2026-10-21')
        ->and($event->payer_guest_id)->toBe($guest->id)
        ->and($event->notes)->toBeNull()
        ->and($guest->phone)->toBe('+60123456789')
        ->and($booking->event_id)->toBe($event->id)
        ->and($booking->tour_rate_plan_id)->toBe($setup['plan']->id)
        ->and($booking->quantity)->toBe(3)
        ->and($booking->unit_amount)->toBe('963.00')
        ->and($booking->folio_id)->toBe(Folio::query()->where('event_id', $event->id)->sole()->id);
});

test('an agent pays for a walk-in tour: the guest names the reservation, the phone is in its notes, and no guest is made', function () {
    $setup = tourSetup();
    $agent = Company::factory()->for($setup['property'])->create();
    $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save();
    $setup['plan']->companies()->attach($agent, ['at_desk' => true, 'in_portal' => false]);
    $guests = Guest::query()->count();

    $this->actingAs($setup['owner'])
        ->post(route('tours.walk-in', $setup['property']->code), walkInTourPayload($setup, ['company_id' => $agent->id, 'override_total' => '900.00', 'override_reason' => 'Agent group rate']))
        ->assertSessionHasNoErrors();

    $event = Event::query()->whereKeyNot($setup['event']->id)->sole();

    expect($event->name)->toBe('Tan Mei Ling')
        ->and($event->payer_company_id)->toBe($agent->id)
        ->and($event->payer_guest_id)->toBeNull()
        ->and($event->notes)->toBe('Guest phone: +60123456789')
        ->and(Folio::query()->where('event_id', $event->id)->sole()->payer_company_id)->toBe($agent->id)
        ->and(FacilityBooking::query()->sole()->unit_amount)->toBe('900.00')
        ->and(Activity::query()->where('event', 'facility_bookings.tour_price_changed')->sole()->properties['reason'])->toBe('Agent group rate')
        ->and(Guest::query()->count())->toBe($guests);
});

test('a refused walk-in tour keeps nothing: no guest, no non-room reservation, no number used', function (string $case, array $errors) {
    $setup = tourSetup();
    $guests = Guest::query()->count();
    $folios = Folio::query()->count();
    $payload = match ($case) {
        'full session' => tap(walkInTourPayload($setup), fn () => $setup['boat']->update(['capacity' => 2])),
        'no price' => walkInTourPayload($setup, ['adults' => 9, 'child_ages' => []]),
        'agent tour with no agent' => tap(walkInTourPayload($setup), fn () => $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save()),
        'no name' => walkInTourPayload($setup, ['guest' => ['full_name' => '']]),
    };

    $this->actingAs($setup['owner'])
        ->post(route('tours.walk-in', $setup['property']->code), $payload)
        ->assertSessionHasErrors($errors);

    expect(Event::query()->pluck('id')->all())->toBe([$setup['event']->id])
        ->and(Guest::query()->count())->toBe($guests)
        ->and(Folio::query()->count())->toBe($folios)
        ->and(FacilityBooking::query()->exists())->toBeFalse();

    [$next] = makeEvent($setup['property'], $setup['owner']);
    expect((int) substr($next->number, -5))->toBe((int) substr($setup['event']->number, -5) + 1);
})->with([
    ['full session', ['starts_at' => 'River boat is fully booked at that time.']],
    ['no price', ['adults' => 'TK07 Kinabatangan River Day Trip has no price for this date or party.']],
    ['agent tour with no agent', ['rate_plan_id' => 'TK07 Kinabatangan River Day Trip is not open to this company.']],
    ['no name', ['guest.full_name' => 'Enter the guest\'s name.']],
]);

test('the agent of a walk-in tour is an active company of the property, picked with company.view', function () {
    $setup = tourSetup();
    $book = fn (User $user, Company $company) => $this->actingAs($user)->post(route('tours.walk-in', $setup['property']->code), walkInTourPayload($setup, ['company_id' => $company->id]));
    $other = Company::factory()->for(Property::factory()->live()->create())->create();
    $staff = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FacilitiesBook, PermissionEnum::EventsManage, PermissionEnum::GuestsManage])->create();

    $book($setup['owner'], $other)->assertSessionHasErrors(['company_id' => 'Choose an active company.']);
    $book($staff, Company::factory()->for($setup['property'])->create())->assertSessionHasErrors('company_id');

    expect(FacilityBooking::query()->exists())->toBeFalse();
});

test('a walk-in tour needs facilities.book, events.manage and guests.manage, and the feature', function () {
    $setup = tourSetup();
    $book = fn (User $user) => $this->actingAs($user)->post(route('tours.walk-in', $setup['property']->code), walkInTourPayload($setup));

    foreach ([
        [PermissionEnum::FacilitiesBook, PermissionEnum::EventsManage],
        [PermissionEnum::FacilitiesBook, PermissionEnum::GuestsManage],
        [PermissionEnum::EventsManage, PermissionEnum::GuestsManage],
    ] as $permissions) {
        $book(User::factory()->for($setup['property'])->withPermissions($permissions)->create())->assertForbidden();
    }

    Feature::for($setup['property'])->deactivate(Facilities::class);
    $book($setup['owner'])->assertNotFound();

    expect(FacilityBooking::query()->exists())->toBeFalse();
});
