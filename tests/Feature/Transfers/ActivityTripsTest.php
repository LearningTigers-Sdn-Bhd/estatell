<?php

use App\Data\Reports\ReportFilters;
use App\Data\Reports\TransferManifestRow;
use App\Enums\FacilityBookedBy;
use App\Enums\FacilityBookingStatus;
use App\Enums\FacilityKind;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Enums\RunKind;
use App\Features\Transportation;
use App\Models\Event;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Property;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Facilities\ActivitySessionBookings;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/EventSetup.php';

/**
 * A lodge with Land transfers and Facilities on: the Sightseeing van (needs a van, 09:00–13:00) with two bookings on
 * 15 Oct 2026 (an event of 3 and an event of 2, plus a cancelled one), the Jungle Walk (no van) with a booking, a
 * 10-seat Lodge van, driver Ali and guide Rosli.
 *
 * @return array{property: Property, owner: User, sightseeing: Facility, walk: Facility, group: Event, couple: Event, van: TransportVehicle, ali: TransportCrewMember, rosli: TransportCrewMember}
 */
function activityTripSetup(): array
{
    ['property' => $property, 'owner' => $owner] = eventSetup();
    Feature::for($property)->activate(Transportation::class, ['road']);
    [$group] = makeEvent($property, $owner, ['name' => 'Borneo Trails group', 'starts_on' => '2026-10-15', 'ends_on' => '2026-10-15']);
    [$couple] = makeEvent($property, $owner, ['name' => 'Lee couple', 'starts_on' => '2026-10-15', 'ends_on' => '2026-10-15']);
    $sightseeing = Facility::factory()->create(['property_id' => $property->id, 'name' => 'Sightseeing van', 'kind' => FacilityKind::Activity, 'booked_by' => FacilityBookedBy::Person, 'capacity' => 12, 'needs_van' => true]);
    $walk = Facility::factory()->create(['property_id' => $property->id, 'name' => 'Jungle Walk', 'kind' => FacilityKind::Activity, 'booked_by' => FacilityBookedBy::Person, 'capacity' => 12]);
    $book = fn (Event $event, Facility $facility, int $quantity, array $attributes = []): FacilityBooking => FacilityBooking::factory()->create([
        'event_id' => $event->id, 'facility_id' => $facility->id, 'booking_date' => '2026-10-15', 'starts_at' => '09:00', 'ends_at' => '13:00', 'quantity' => $quantity, ...$attributes,
    ]);
    $book($group, $sightseeing, 3);
    $book($couple, $sightseeing, 2, ['notes' => 'Pick up at the jetty']);
    $book($couple, $sightseeing, 4, ['status' => FacilityBookingStatus::Cancelled]);
    $book($group, $walk, 3);

    return [
        'property' => $property,
        'owner' => $owner,
        'sightseeing' => $sightseeing,
        'walk' => $walk,
        'group' => $group,
        'couple' => $couple,
        'van' => TransportVehicle::factory()->road()->for($property)->create(['name' => 'Lodge van', 'registration' => 'SA 1234 B', 'seats' => 10]),
        'ali' => TransportCrewMember::factory()->driver()->for($property)->create(['name' => 'Ali', 'works_for' => null]),
        'rosli' => TransportCrewMember::factory()->driver()->for($property)->create(['name' => 'Rosli', 'works_for' => null]),
    ];
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $picks
 * @return array<string, mixed>
 */
function activityTripPayload(array $setup, array $picks = []): array
{
    return ['facility_id' => $setup['sightseeing']->id, 'date' => '2026-10-15', 'starts_at' => '09:00', 'ends_at' => '13:00', ...$picks];
}

test('the Transfers page lists each booked session of an activity that needs a van, with its live bookings', function () {
    $setup = activityTripSetup();
    $desk = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReservationsView])->create();

    $this->actingAs($setup['owner'])
        ->get(route('transfers.index', [$setup['property']->code, 'date' => '2026-10-14', 'to' => '2026-10-16']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('activityTrips', 1)
            ->where('activityTrips.0.key', "{$setup['sightseeing']->id}.2026-10-15.09:00-13:00")
            ->where('activityTrips.0.activity', 'Sightseeing van')
            ->where('activityTrips.0.leavesAt', '09:00')
            ->where('activityTrips.0.minutes', 240)
            ->where('activityTrips.0.runId', null)
            ->where('activityTrips.0.pax', 5)
            ->where('activityTrips.0.bookings', fn ($bookings): bool => collect($bookings)->pluck('owner')->sort()->values()->all() === ['Borneo Trails group', 'Lee couple']));

    $this->actingAs($desk)
        ->get(route('transfers.index', [$setup['property']->code, 'date' => '2026-10-15']))
        ->assertInertia(fn (Assert $page) => $page->where('activityTrips.0.bookings.0.owner', null)->where('activityTrips.0.bookings.0.phone', null));
});

test('an activity trip goes on a van with a driver, guide and time, and comes off again', function () {
    $setup = activityTripSetup();
    $code = $setup['property']->code;
    $this->actingAs($setup['owner']);

    $this->put(route('transfers.activity-trip', $code), activityTripPayload($setup, [
        'transfer_vehicle_id' => $setup['van']->id, 'transfer_driver_id' => $setup['ali']->id, 'transfer_guide_id' => $setup['rosli']->id, 'pickup_time' => '08:45',
    ]))->assertRedirect()->assertInertiaFlash('toast.message', 'Activity trip put on the van.');

    $run = TransportRun::query()->where('kind', RunKind::Activity->value)->with('crew')->sole();
    expect([$run->facility_id, $run->date->toDateString(), $run->slot_starts_at, $run->slot_ends_at, $run->leaves_at, $run->vehicle_id])
        ->toBe([$setup['sightseeing']->id, '2026-10-15', '09:00:00', '13:00:00', '08:45:00', $setup['van']->id])
        ->and($run->crew->mapWithKeys(fn (TransportCrewMember $member): array => [$member->name => (bool) $member->pivot->in_charge])->all())->toBe(['Ali' => true, 'Rosli' => false])
        ->and(Activity::query()->where('event', 'activity_trip.assigned')->count())->toBe(1);

    $this->get(route('transfers.index', [$code, 'date' => '2026-10-15']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activityTrips.0.runId', $run->id)
            ->where('activityTrips.0.leavesAt', '08:45')
            ->where('activityTrips.0.minutes', 255)
            ->where('activityTrips.0.vehicleId', $setup['van']->id)
            ->where('activityTrips.0.driverId', $setup['ali']->id)
            ->where('activityTrips.0.guideId', $setup['rosli']->id));

    $session = app(ActivitySessionBookings::class)->forKey($setup['property'], "{$setup['sightseeing']->id}.2026-10-15.09:00-13:00");
    expect([$session?->needsVan, $session?->van])->toBe([true, 'Lodge van · Ali']);

    // A second pick changes the same run: one van run per session, and the time stays when none is sent.
    $this->put(route('transfers.activity-trip', $code), activityTripPayload($setup, ['transfer_vehicle_id' => $setup['van']->id, 'transfer_driver_id' => $setup['rosli']->id]))->assertSessionHasNoErrors();
    $run->refresh()->load('crew');
    expect(TransportRun::query()->where('kind', RunKind::Activity->value)->count())->toBe(1)
        ->and($run->leaves_at)->toBe('08:45:00')
        ->and($run->crew->pluck('name')->all())->toBe(['Rosli']);

    $this->put(route('transfers.activity-trip', $code), activityTripPayload($setup, ['transfer_vehicle_id' => null, 'transfer_driver_id' => null]))
        ->assertInertiaFlash('toast.message', 'Activity trip removed from the van.');
    expect(TransportRun::query()->where('kind', RunKind::Activity->value)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'activity_trip.removed')->count())->toBe(1);
});

test('a trip is refused for an activity with no van, a session with no booking, a past date, a van that is off and another property', function () {
    $setup = activityTripSetup();
    $other = activityTripSetup();
    $code = $setup['property']->code;
    $picks = fn (array $setup): array => ['transfer_vehicle_id' => $setup['van']->id, 'transfer_driver_id' => $setup['ali']->id];
    $this->actingAs($setup['owner']);

    $this->put(route('transfers.activity-trip', $code), [...activityTripPayload($setup, $picks($setup)), 'facility_id' => $setup['walk']->id])
        ->assertInertiaFlash('toast.message', 'This activity has no booking at that time any more. Reload the page.');
    $this->put(route('transfers.activity-trip', $code), [...activityTripPayload($setup, $picks($setup)), 'starts_at' => '14:00', 'ends_at' => '16:00'])
        ->assertInertiaFlash('toast.message', 'This activity has no booking at that time any more. Reload the page.');
    $this->put(route('transfers.activity-trip', $code), [...activityTripPayload($setup, $picks($setup)), 'facility_id' => $other['sightseeing']->id])
        ->assertInertiaFlash('toast.message', 'This activity has no booking at that time any more. Reload the page.');
    $this->put(route('transfers.activity-trip', $code), [...activityTripPayload($setup, $picks($setup)), 'date' => '2026-10-13'])
        ->assertInertiaFlash('toast.message', 'This date is closed. Past dates are read only.');

    $setup['van']->update(['active' => false]);
    $this->put(route('transfers.activity-trip', $code), activityTripPayload($setup, $picks($setup)))
        ->assertInertiaFlash('toast.message', 'Pick an available vehicle.');

    expect(TransportRun::query()->where('kind', RunKind::Activity->value)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'like', 'activity_trip.%')->exists())->toBeFalse();

    $desk = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReservationsView])->create();
    $this->actingAs($desk)->put(route('transfers.activity-trip', $code), activityTripPayload($setup, $picks($setup)))->assertForbidden();
});

test('the Transfer manifest prints each booking of an activity trip with its van, and keeps the order of the sent keys', function () {
    $setup = activityTripSetup();
    $this->actingAs($setup['owner']);
    setPermissionsTeamId($setup['property']->id);
    $this->put(route('transfers.activity-trip', $setup['property']->code), activityTripPayload($setup, ['transfer_vehicle_id' => $setup['van']->id, 'transfer_driver_id' => $setup['ali']->id]))->assertSessionHasNoErrors();
    $report = ReportKey::TransferManifest;
    $filters = new ReportFilters(from: '2026-10-15', to: '2026-10-15');

    $rows = $report->report()->rows($setup['property'], $filters);
    $sections = $report->sections($rows, $filters);

    expect(array_map(fn (TransferManifestRow $row): array => [$row->pickup, $row->direction, $row->route, $row->lead_guest, $row->total, $row->vehicle, $row->driver], $rows))->toBe([
        ['09:00', 'Activity', 'Sightseeing van', 'Borneo Trails group', 3, 'Lodge van · SA 1234 B', 'Ali'],
        ['09:00', 'Activity', 'Sightseeing van', 'Lee couple', 2, 'Lodge van · SA 1234 B', 'Ali'],
    ])
        ->and($rows[1]->note)->toBe('Pick up at the jetty')
        ->and(array_map(fn ($section): string => $section->title, $sections))->toBe(['Lodge van · SA 1234 B · Ali']);

    $picked = $report->report()->rows($setup['property'], $filters, [$rows[1]->key, $rows[0]->key]);
    expect(array_map(fn (TransferManifestRow $row): int|string => $row->key, $picked))->toBe([$rows[1]->key, $rows[0]->key]);

    $csv = $this->post(route('transfers.spreadsheet', $setup['property']->code), ['date' => '2026-10-15', 'format' => 'csv', 'rowKeys' => [$rows[0]->key]])->assertOk();
    expect(file_get_contents($csv->getFile()->getPathname()))->toContain('Borneo Trails group')->not->toContain('Lee couple');
});

test('an activity says it needs a van in its settings, offered only with Land transfers on', function () {
    $setup = activityTripSetup();
    $code = $setup['property']->code;
    $this->actingAs($setup['owner']);

    $this->put(route('settings.activities.update', [$code, $setup['walk']]), [
        'name' => 'Jungle Walk', 'booked_by' => 'person', 'capacity' => '12', 'rate_basis' => 'each', 'default_amount' => '50.00', 'active' => '1', 'needs_van' => true,
    ])->assertSessionHasNoErrors();
    expect($setup['walk']->refresh()->needs_van)->toBeTrue();

    $this->get(route('settings.activities.show', [$code, $setup['walk']]))
        ->assertInertia(fn (Assert $page) => $page->where('facility.needsVan', true)->where('hasLandTransfers', true));

    Feature::for($setup['property'])->activate(Transportation::class, ['boat']);
    $this->get(route('settings.activities.index', $code))->assertInertia(fn (Assert $page) => $page->where('hasLandTransfers', false));
});

test('the queries of the Transfers page and the manifest do not grow with the activity trips', function () {
    $setup = activityTripSetup();
    $code = $setup['property']->code;
    $this->actingAs($setup['owner']);
    $put = fn (string $date, string $starts, string $ends) => $this->put(route('transfers.activity-trip', $code), [
        'facility_id' => $setup['sightseeing']->id, 'date' => $date, 'starts_at' => $starts, 'ends_at' => $ends,
        'transfer_vehicle_id' => $setup['van']->id, 'transfer_driver_id' => $setup['ali']->id, 'transfer_guide_id' => $setup['rosli']->id,
    ])->assertSessionHasNoErrors();
    $count = function () use ($code): array {
        $queries = [];

        foreach (['page' => fn () => $this->get(route('transfers.index', [$code, 'date' => '2026-10-15', 'to' => '2026-10-17']))->assertOk(),
            'manifest' => fn () => $this->post(route('transfers.spreadsheet', $code), ['date' => '2026-10-15', 'to' => '2026-10-17', 'format' => 'csv'])->assertOk()] as $name => $request) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $request();
            $queries[$name] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        return $queries;
    };
    $put('2026-10-15', '09:00', '13:00');
    $count(); // Warms the caches (permissions, feature flags) so both counts are of the same work.
    $one = $count();

    foreach (['2026-10-16', '2026-10-17'] as $date) {
        foreach ([['09:00', '13:00'], ['14:00', '17:00']] as [$starts, $ends]) {
            FacilityBooking::factory()->create(['event_id' => $setup['group']->id, 'facility_id' => $setup['sightseeing']->id, 'booking_date' => $date, 'starts_at' => $starts, 'ends_at' => $ends, 'quantity' => 2]);
            FacilityBooking::factory()->create(['event_id' => $setup['couple']->id, 'facility_id' => $setup['sightseeing']->id, 'booking_date' => $date, 'starts_at' => $starts, 'ends_at' => $ends, 'quantity' => 2]);
            $put($date, $starts, $ends);
        }
    }

    expect($count())->toBe($one);
});
