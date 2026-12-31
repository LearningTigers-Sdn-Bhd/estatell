<?php

use App\Actions\Channels\IngestChannelBooking;
use App\Actions\Reservations\UpdateBookingDetails;
use App\Enums\BookingSourceType;
use App\Enums\ChannelPropertyStatus;
use App\Enums\DefaultRoleEnum;
use App\Enums\ReservationStatus;
use App\Models\BookingSource;
use App\Models\Company;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\BookingDetailLocks;
use Database\Factories\BookingSourceFactory;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/ChannelBooking.php';

/**
 * @return array{user: User, property: Property, reservation: Reservation, direct: BookingSource, ota: BookingSource, companySource: BookingSource, company: Company}
 */
function bookingDetailsSetup(DefaultRoleEnum $role = DefaultRoleEnum::FrontDesk): array
{
    $user = User::factory()->withRole($role)->create();
    $direct = BookingSourceFactory::directFor($user->property_id);
    $reservation = Reservation::factory()->create(['property_id' => $user->property_id, 'booking_source_id' => $direct->id, 'external_reference' => null]);
    ReservationUnit::factory()->for($reservation)->withNights()->create();

    return [
        'user' => $user,
        'property' => $user->property,
        'reservation' => $reservation,
        'direct' => $direct,
        'ota' => BookingSourceFactory::otaFor($user->property_id),
        'companySource' => BookingSourceFactory::systemFor($user->property_id, BookingSourceType::Company),
        'company' => Company::factory()->for($user->property)->create(['credit_limit' => null]),
    ];
}

function bookingDetailsUrl(Property $property, Reservation $reservation): string
{
    return route('reservations.booking-details.update', ['property' => $property->code, 'reservation' => $reservation->id]);
}

test('staff save every booking detail together', function () {
    $setup = bookingDetailsSetup();
    $seller = User::factory()->for($setup['property'])->create();
    $segment = MarketSegment::factory()->create(['property_id' => $setup['property']->id]);

    $this->actingAs($setup['user'])
        ->put(bookingDetailsUrl($setup['property'], $setup['reservation']), [
            'booking_source_id' => $setup['companySource']->id,
            'external_reference' => ' PO-7781 ',
            'company_id' => $setup['company']->id,
            'sales_person_id' => $seller->id,
            'market_segment_id' => $segment->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Booking details saved.');

    expect($setup['reservation']->fresh())
        ->booking_source_id->toBe($setup['companySource']->id)
        ->external_reference->toBe('PO-7781')
        ->company_id->toBe($setup['company']->id)
        ->sales_person_id->toBe($seller->id)
        ->market_segment_id->toBe($segment->id);
});

test('one refused field saves nothing and logs nothing', function () {
    $setup = bookingDetailsSetup();
    $deactivated = User::factory()->for($setup['property'])->deactivated()->create();
    Activity::query()->delete();

    $this->actingAs($setup['user'])
        ->put(bookingDetailsUrl($setup['property'], $setup['reservation']), [
            'booking_source_id' => $setup['ota']->id,
            'external_reference' => 'BK-1',
            'company_id' => $setup['company']->id,
            'sales_person_id' => $deactivated->id,
        ])
        ->assertSessionHasErrors('sales_person_id');

    expect($setup['reservation']->fresh())
        ->booking_source_id->toBe($setup['direct']->id)
        ->external_reference->toBeNull()
        ->company_id->toBeNull()
        ->and($setup['reservation']->folios()->where('type', 'master')->exists())->toBeFalse()
        ->and(Activity::query()->count())->toBe(0);
});

test('fields that are not sent and values that stay the same change and log nothing', function () {
    $setup = bookingDetailsSetup();
    $setup['direct']->update(['is_active' => false]);
    $setup['reservation']->forceFill(['external_reference' => 'BK-1', 'company_id' => $setup['company']->id])->save();
    Activity::query()->delete();

    $result = app(UpdateBookingDetails::class)($setup['user'], $setup['reservation'], ['booking_source_id' => $setup['direct']->id, 'external_reference' => 'BK-1']);

    expect($result->isRefused())->toBeFalse()
        ->and($setup['reservation']->fresh())
        ->booking_source_id->toBe($setup['direct']->id)
        ->external_reference->toBe('BK-1')
        ->company_id->toBe($setup['company']->id)
        ->and(Activity::query()->count())->toBe(0);
});

test('a source that cannot be picked is refused', function (Closure $source) {
    $setup = bookingDetailsSetup();

    $this->actingAs($setup['user'])
        ->put(bookingDetailsUrl($setup['property'], $setup['reservation']), ['booking_source_id' => $source($setup['property'])->id])
        ->assertSessionHasErrors(['booking_source_id' => 'This booking source is not available. Pick another.']);

    expect($setup['reservation']->fresh()->booking_source_id)->toBe($setup['direct']->id);
})->with([
    'Booking Engine' => [fn (Property $property) => BookingSourceFactory::systemFor($property->id, BookingSourceType::BookingEngine)],
    'turned off' => [fn (Property $property) => BookingSource::factory()->inactive()->create(['property_id' => $property->id])],
    'another property' => [fn (Property $property) => BookingSource::factory()->create()],
]);

test('a walk-in can change to another source', function () {
    $setup = bookingDetailsSetup();
    $setup['reservation']->forceFill(['booking_source_id' => BookingSourceFactory::systemFor($setup['property']->id, BookingSourceType::WalkIn)->id])->save();

    $result = app(UpdateBookingDetails::class)($setup['user'], $setup['reservation'], ['booking_source_id' => $setup['direct']->id]);

    expect($result->isRefused())->toBeFalse()
        ->and($setup['reservation']->fresh()->booking_source_id)->toBe($setup['direct']->id);
});

test('a booking can change to the Walk-in source, also when it is closed', function (ReservationStatus $status) {
    $setup = bookingDetailsSetup();
    $setup['reservation']->forceFill(['status' => $status])->save();
    $walkIn = BookingSourceFactory::systemFor($setup['property']->id, BookingSourceType::WalkIn);

    $this->actingAs($setup['user'])
        ->put(bookingDetailsUrl($setup['property'], $setup['reservation']), ['booking_source_id' => $walkIn->id])
        ->assertSessionHasNoErrors();

    expect($setup['reservation']->fresh()->booking_source_id)->toBe($walkIn->id);
})->with([ReservationStatus::Confirmed, ReservationStatus::Completed]);

test('a Booking Engine booking keeps its source and its other details can change', function () {
    $setup = bookingDetailsSetup();
    $engine = BookingSourceFactory::systemFor($setup['property']->id, BookingSourceType::BookingEngine);
    $setup['reservation']->forceFill(['booking_source_id' => $engine->id])->save();
    $url = bookingDetailsUrl($setup['property'], $setup['reservation']);

    $this->actingAs($setup['user'])->put($url, ['booking_source_id' => $setup['direct']->id])
        ->assertSessionHasErrors(['booking_source_id' => 'The source of an online or channel manager booking cannot change.']);

    $this->put($url, ['booking_source_id' => $engine->id, 'external_reference' => 'WEB-1'])->assertSessionHasNoErrors();

    expect($setup['reservation']->fresh())
        ->booking_source_id->toBe($engine->id)
        ->external_reference->toBe('WEB-1');
});

test('a channel manager booking keeps its source and reference, also after the property leaves the channel manager', function (bool $disconnected) {
    Queue::fake();
    fakeChannexAck();
    $setup = channelBookingSetup();
    app(IngestChannelBooking::class)(storeChannelRevision($setup));
    $reservation = Reservation::query()->sole();
    $source = $reservation->booking_source_id;

    if ($disconnected) {
        $setup['channelProperty']->update(['status' => ChannelPropertyStatus::NotSynced]);
    }

    expect(app(BookingDetailLocks::class))
        ->locksSource($reservation)->toBeTrue()
        ->locksReference($reservation)->toBeTrue();

    $url = bookingDetailsUrl($setup['property'], $reservation);

    $this->actingAs($setup['user'])->put($url, ['booking_source_id' => BookingSourceFactory::directFor($setup['property']->id)->id])
        ->assertSessionHasErrors(['booking_source_id' => 'The source of an online or channel manager booking cannot change.']);
    $this->put($url, ['external_reference' => 'BK-2'])
        ->assertSessionHasErrors(['external_reference' => 'This reference came from the channel manager, so it cannot change.']);
    $this->put($url, ['booking_source_id' => $source, 'external_reference' => 'BDC-9996013801', 'sales_person_id' => $setup['user']->id])
        ->assertSessionHasNoErrors();

    expect($reservation->fresh())
        ->booking_source_id->toBe($source)
        ->external_reference->toBe('BDC-9996013801')
        ->sales_person_id->toBe($setup['user']->id);
})->with(['connected' => [false], 'disconnected' => [true]]);

test('a Company / Travel agent source needs a company, and leaving it keeps the company', function () {
    $setup = bookingDetailsSetup();
    $url = bookingDetailsUrl($setup['property'], $setup['reservation']);

    $this->actingAs($setup['user'])->put($url, ['booking_source_id' => $setup['companySource']->id])
        ->assertSessionHasErrors(['company_id' => 'Select the company.']);

    $this->put($url, ['booking_source_id' => $setup['companySource']->id, 'company_id' => $setup['company']->id])->assertSessionHasNoErrors();

    $this->put($url, ['company_id' => null])->assertSessionHasErrors(['company_id' => 'Select the company.']);

    $this->put($url, ['booking_source_id' => $setup['direct']->id])->assertSessionHasNoErrors();

    expect($setup['reservation']->fresh())
        ->booking_source_id->toBe($setup['direct']->id)
        ->company_id->toBe($setup['company']->id);
});

test('a closed reservation keeps its company and its other details can change', function (ReservationStatus $status) {
    $setup = bookingDetailsSetup();
    $setup['reservation']->forceFill(['status' => $status])->save();
    $url = bookingDetailsUrl($setup['property'], $setup['reservation']);

    $this->actingAs($setup['user'])->put($url, ['company_id' => $setup['company']->id])
        ->assertSessionHasErrors(['company_id' => 'This reservation is closed, so its company cannot change.']);

    $this->put($url, ['booking_source_id' => $setup['ota']->id, 'external_reference' => 'BK-1', 'company_id' => null, 'sales_person_id' => $setup['user']->id])
        ->assertSessionHasNoErrors();

    expect($setup['reservation']->fresh())
        ->booking_source_id->toBe($setup['ota']->id)
        ->external_reference->toBe('BK-1')
        ->company_id->toBeNull()
        ->sales_person_id->toBe($setup['user']->id);
})->with([ReservationStatus::Completed, ReservationStatus::Cancelled]);

test('a company over its credit limit needs a reason from staff who may override', function () {
    $setup = bookingDetailsSetup(DefaultRoleEnum::Manager);
    $setup['company']->update(['credit_limit' => '1.00']);
    $frontDesk = User::factory()->for($setup['property'])->withRole(DefaultRoleEnum::FrontDesk)->create();
    $url = bookingDetailsUrl($setup['property'], $setup['reservation']);
    $body = ['company_id' => $setup['company']->id, 'credit_override_reason' => 'Owner agreed'];

    $this->actingAs($frontDesk)->put($url, $body)->assertSessionHasErrors('credit_override_reason');
    expect($setup['reservation']->fresh()->company_id)->toBeNull();

    $this->actingAs($setup['user'])->put($url, $body)->assertSessionHasNoErrors();
    expect($setup['reservation']->fresh()->company_id)->toBe($setup['company']->id);
});

test('staff without company.view cannot change the company or pick the Company / Travel agent source', function () {
    $setup = bookingDetailsSetup();
    $setup['reservation']->forceFill(['company_id' => $setup['company']->id])->save();
    $clerk = User::factory()->for($setup['property'])->withPermissions(['reservations.view', 'reservations.manage'])->create();
    $url = bookingDetailsUrl($setup['property'], $setup['reservation']);

    $this->actingAs($clerk)->put($url, ['company_id' => null])->assertSessionHasErrors(['company_id' => 'You may not change the company.']);
    $this->put($url, ['booking_source_id' => $setup['companySource']->id])->assertSessionHasErrors('booking_source_id');
    $this->put($url, ['booking_source_id' => $setup['ota']->id])->assertSessionHasNoErrors();

    expect($setup['reservation']->fresh())
        ->booking_source_id->toBe($setup['ota']->id)
        ->company_id->toBe($setup['company']->id);
});

test('the route needs reservations.manage and stays in its property', function () {
    $setup = bookingDetailsSetup();
    $finance = User::factory()->for($setup['property'])->withRole(DefaultRoleEnum::Finance)->create();
    $other = Reservation::factory()->create(['external_reference' => null]);

    $this->actingAs($finance)->put(bookingDetailsUrl($setup['property'], $setup['reservation']), ['external_reference' => 'X'])->assertForbidden();
    $this->actingAs($setup['user'])->put(bookingDetailsUrl($setup['property'], $other), ['external_reference' => 'X'])->assertNotFound();

    expect($setup['reservation']->fresh()->external_reference)->toBeNull()
        ->and($other->fresh()->external_reference)->toBeNull();
});

test('the activity tab shows the old and new source and reference', function () {
    $setup = bookingDetailsSetup();
    PropertySetting::factory()->for($setup['property'])->create();
    app(UpdateBookingDetails::class)($setup['user'], $setup['reservation'], ['booking_source_id' => $setup['ota']->id, 'external_reference' => 'BK-1']);

    $this->actingAs($setup['user'])
        ->get(route('reservations.activity', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('activity.data', fn ($entries) => collect($entries)->pluck('text')
            ->intersect(['Booking source: Direct → Booking.com', 'External reference: None → BK-1'])->count() === 2));
});

/**
 * The options the Edit booking details Sheet asks for when it opens.
 *
 * @param  array{user: User, property: Property, reservation: Reservation}  $setup
 * @return array{sources: list<array{id: int, name: string}>, sourceLocked: bool, referenceLocked: bool}|null
 */
function bookingDetailsOptions(array $setup, ?User $as = null): ?array
{
    $url = route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);
    test()->actingAs($as ?? $setup['user'])->get($url)->assertOk();

    return test()->get(
        $url,
        ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'reservations/show', 'X-Inertia-Partial-Data' => 'bookingDetailsOptions', 'X-Inertia-Version' => Inertia::getVersion()],
    )->assertOk()->json('props.bookingDetailsOptions');
}

test('the Sheet offers the active Direct, OTA, Company and Walk-in sources, and the page loads them only when asked', function () {
    $setup = bookingDetailsSetup();
    PropertySetting::factory()->for($setup['property'])->create();
    BookingSource::factory()->inactive()->create(['property_id' => $setup['property']->id]);
    $walkIn = BookingSourceFactory::systemFor($setup['property']->id, BookingSourceType::WalkIn);
    BookingSourceFactory::systemFor($setup['property']->id, BookingSourceType::BookingEngine);

    $options = bookingDetailsOptions($setup);

    expect(array_column($options['sources'], 'id'))->toBe([$setup['direct']->id, $setup['ota']->id, $setup['companySource']->id, $walkIn->id])
        ->and($options['sourceLocked'])->toBeFalse()
        ->and($options['referenceLocked'])->toBeFalse();

    $this->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('reservation.bookingSourceId', $setup['direct']->id)
            ->missing('bookingDetailsOptions'));
});

test('the Sheet keeps the booking\'s own source when it can no longer be picked', function () {
    $setup = bookingDetailsSetup();
    PropertySetting::factory()->for($setup['property'])->create();
    $setup['direct']->update(['is_active' => false]);
    $setup['direct']->delete();

    expect(array_column(bookingDetailsOptions($setup)['sources'], 'id'))->toContain($setup['direct']->id);
});

test('the Sheet leaves out the Company source when the booking cannot get a company', function (string $case) {
    $setup = bookingDetailsSetup();
    PropertySetting::factory()->for($setup['property'])->create();
    $user = $setup['user'];

    if ($case === 'closed') {
        $setup['reservation']->forceFill(['status' => ReservationStatus::Completed])->save();
    } else {
        $user = User::factory()->for($setup['property'])->withPermissions(['reservations.view', 'reservations.manage'])->create();
    }

    expect(array_column(bookingDetailsOptions($setup, $user)['sources'], 'id'))->toBe([$setup['direct']->id, $setup['ota']->id]);
})->with(['a closed booking with none' => 'closed', 'staff without company.view' => 'no-permission']);

test('the Sheet locks the source of a Booking Engine booking, and Finance gets no options', function () {
    $setup = bookingDetailsSetup();
    PropertySetting::factory()->for($setup['property'])->create();
    $engine = BookingSourceFactory::systemFor($setup['property']->id, BookingSourceType::BookingEngine);
    $setup['reservation']->forceFill(['booking_source_id' => $engine->id])->save();
    $finance = User::factory()->for($setup['property'])->withRole(DefaultRoleEnum::Finance)->create();

    expect(bookingDetailsOptions($setup))
        ->sourceLocked->toBeTrue()
        ->referenceLocked->toBeFalse()
        ->and(array_column(bookingDetailsOptions($setup)['sources'], 'id'))->toContain($engine->id)
        ->and(bookingDetailsOptions($setup, $finance))->toBeNull();
});
