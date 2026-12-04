<?php

use App\Actions\Boats\AddSailingBoat;
use App\Actions\Boats\MoveBoatTrips;
use App\Actions\Boats\RemoveSailing;
use App\Actions\Boats\ResetDepartureDate;
use App\Actions\Boats\SaveSailing;
use App\Actions\Boats\UpdateBoatDeparture;
use App\Data\Boats\SailingData;
use App\Data\Reports\ReportFilters;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use App\Models\UnitAddOn;
use App\Services\Boats\BoatSeats;
use App\Services\Boats\DateSailings;
use App\Services\Boats\SailingLabels;
use App\Services\Reports\BoatManifestReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/BoatSailingHelpers.php';

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

test('a date with no rows runs as the timetable: the in-memory main sailing has the default boat and crew', function () {
    $setup = sailingSetup();
    $main = sailingMain($setup);

    expect(TransportRun::query()->count())->toBe(0)
        ->and($main->sailing)->toBeNull()
        ->and($main->isMain)->toBeTrue()
        ->and($main->boat->name)->toBe('MV Sand Bay 1')
        ->and($main->inCharge()->name)->toBe('Din')
        ->and($main->assistants()->pluck('name')->all())->toBe(['Razak'])
        ->and([$main->leavesAt, $main->arrivesAt, $main->timeChanged, $main->seats])->toBe(['09:00', '09:45', false, 12])
        ->and(app(SailingLabels::class)->title($main, true))->toBe('Boat in · 09:00 Kuala Besut jetty → 09:45 · MV Sand Bay 1 · Din (in charge), Razak');
});

test('trips with no sailing are on the main sailing, and a moved trip is on its own sailing', function () {
    $setup = sailingSetup();
    $plain = sailingTrip($setup, $setup['departure']);
    $moved = sailingTrip($setup, $setup['departure']);
    $added = ($a = app(AddSailingBoat::class))($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id))->sailing;
    $moved->update(['transport_run_id' => $added->id]);

    $sailings = app(DateSailings::class)->forDate($setup['property'], $setup['date']);
    $service = app(DateSailings::class);
    [$main, $second] = $sailings[$setup['departure']->id];

    expect($service->sailingOf($plain->refresh(), $sailings)->key())->toBe($main->key())
        ->and($service->sailingOf($moved->refresh(), $sailings)->key())->toBe($second->key())
        ->and($service->tripsOn($main)->pluck('unit_transport_legs.id')->all())->toBe([$plain->id])
        ->and($service->tripsOn($second)->pluck('unit_transport_legs.id')->all())->toBe([$moved->id]);
});

test('the first change stores the main sailing with the copied boat and crew', function () {
    $setup = sailingSetup();

    $result = app(SaveSailing::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(
        boatId: $setup['spare']->id,
        inChargeId: $setup['din']->id,
        assistantIds: [$setup['razak']->id],
    ));
    $sailing = TransportRun::query()->sole();

    expect($result->isRefused())->toBeFalse()
        ->and($sailing->vehicle_id)->toBe($setup['spare']->id)
        ->and($sailing->transport_departure_id)->toBe($setup['departure']->id)
        ->and($sailing->date->toDateString())->toBe('2026-10-20')
        ->and($sailing->crew->pluck('name')->all())->toBe(['Din', 'Razak'])
        ->and((bool) $sailing->crew->first()->pivot->in_charge)->toBeTrue()
        ->and(Activity::query()->where('event', 'boat_sailing.saved')->count())->toBe(1);

    // A later change of the timetable default does not touch the stored sailing.
    $setup['departure']->update(['default_vehicle_id' => $setup['boat']->id]);
    $setup['departure']->crew()->detach();

    expect(sailingMain($setup)->boat->name)->toBe('MV Sand Bay 2')
        ->and(sailingMain($setup)->crew)->toHaveCount(2);
});

test('only the crew changes: the boat is copied, and a save that changes nothing stores and logs nothing', function () {
    $setup = sailingSetup();
    $same = new SailingData(boatId: $setup['boat']->id, inChargeId: $setup['din']->id, assistantIds: [$setup['razak']->id]);

    expect(app(SaveSailing::class)($setup['owner'], $setup['departure'], $setup['date'], $same)->isRefused())->toBeFalse()
        ->and(TransportRun::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'boat_sailing.saved')->count())->toBe(0);

    app(SaveSailing::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['boat']->id, inChargeId: $setup['razak']->id));
    $sailing = TransportRun::query()->sole();

    expect($sailing->vehicle_id)->toBe($setup['boat']->id)
        ->and($sailing->crew->pluck('name')->all())->toBe(['Razak'])
        ->and(app(SaveSailing::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['boat']->id, inChargeId: $setup['razak']->id))->sailing->is($sailing))->toBeTrue()
        ->and(Activity::query()->where('event', 'boat_sailing.saved')->count())->toBe(1);
});

test('adding a boat stores the main sailing first and the new sailing is the second', function () {
    $setup = sailingSetup();

    $result = app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id, inChargeId: $setup['razak']->id));
    $sailings = TransportRun::query()->orderBy('id')->get();
    $views = app(DateSailings::class)->forDate($setup['property'], $setup['date'], [$setup['departure']->id])[$setup['departure']->id];

    expect($result->isRefused())->toBeFalse()
        ->and($sailings)->toHaveCount(2)
        ->and($sailings[0]->vehicle_id)->toBe($setup['boat']->id)
        ->and($sailings[0]->crew->pluck('name')->all())->toBe(['Din', 'Razak'])
        ->and($sailings[1]->is($result->sailing))->toBeTrue()
        ->and($sailings[1]->vehicle_id)->toBe($setup['spare']->id)
        ->and(array_map(fn ($view) => $view->isMain, $views))->toBe([true, false])
        ->and(Activity::query()->where('event', 'boat_sailing.boat_added')->count())->toBe(1);
});

test('an added boat is removed when it has no guests, and the main sailing is not removed', function () {
    $setup = sailingSetup();
    $added = app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id))->sailing;
    $main = TransportRun::query()->orderBy('id')->first();

    expect(app(RemoveSailing::class)($setup['owner'], $main)->refusal)->toBe('sailing_is_main');

    $trip = sailingTrip($setup, $setup['departure']);
    $trip->update(['transport_run_id' => $added->id]);

    $refused = app(RemoveSailing::class)($setup['owner'], $added);

    expect($refused->refusal)->toBe('sailing_has_guests')
        ->and($refused->guests)->toBe(2)
        ->and(TransportRun::query()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'boat_sailing.removed')->count())->toBe(0);

    $trip->update(['transport_run_id' => null]);

    expect(app(RemoveSailing::class)($setup['owner'], $added)->isRefused())->toBeFalse()
        ->and(TransportRun::query()->count())->toBe(1)
        ->and(Activity::query()->where('event', 'boat_sailing.removed')->count())->toBe(1);
});

test('Default deletes the stored sailings, and is refused while an added boat has guests', function () {
    $setup = sailingSetup();
    $added = app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id))->sailing;
    $trip = sailingTrip($setup, $setup['departure']);
    $trip->update(['transport_run_id' => $added->id]);

    $refused = app(ResetDepartureDate::class)($setup['owner'], $setup['departure'], $setup['date']);

    expect($refused->refusal)->toBe('sailing_has_guests')
        ->and(TransportRun::query()->count())->toBe(2);

    $trip->update(['transport_run_id' => null]);

    expect(app(ResetDepartureDate::class)($setup['owner'], $setup['departure'], $setup['date'])->isRefused())->toBeFalse()
        ->and(TransportRun::query()->count())->toBe(0)
        ->and(sailingMain($setup)->sailing)->toBeNull()
        ->and(Activity::query()->where('event', 'boat_sailing.reset')->count())->toBe(1)
        ->and(app(ResetDepartureDate::class)($setup['owner'], $setup['departure'], $setup['date'])->isRefused())->toBeFalse()
        ->and(Activity::query()->where('event', 'boat_sailing.reset')->count())->toBe(1);
});

test('a date before the business date is closed, and a boat or crew that is off or foreign is unavailable', function () {
    $setup = sailingSetup();
    $save = app(SaveSailing::class);
    $off = TransportVehicle::factory()->boat()->for($setup['property'])->create(['active' => false]);
    $foreign = TransportVehicle::factory()->boat()->create();
    $offCrew = TransportCrewMember::factory()->for($setup['property'])->inactive()->create();

    expect($save($setup['owner'], $setup['departure'], CarbonImmutable::parse('2026-10-09'), new SailingData(boatId: $setup['spare']->id))->refusal)->toBe('date_closed')
        ->and(app(AddSailingBoat::class)($setup['owner'], $setup['departure'], CarbonImmutable::parse('2026-10-09'), new SailingData(boatId: $setup['spare']->id))->refusal)->toBe('date_closed')
        ->and(app(ResetDepartureDate::class)($setup['owner'], $setup['departure'], CarbonImmutable::parse('2026-10-09'))->refusal)->toBe('date_closed')
        ->and($save($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $off->id))->refusal)->toBe('boat_unavailable')
        ->and($save($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $foreign->id))->refusal)->toBe('boat_unavailable')
        ->and($save($setup['owner'], $setup['departure'], $setup['date'], new SailingData(inChargeId: $offCrew->id))->refusal)->toBe('boat_unavailable')
        ->and(app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData)->refusal)->toBe('boat_unavailable')
        ->and(TransportRun::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

test('a boat turned off since the sailing was stored can stay on it, and assistants need someone in charge', function () {
    $setup = sailingSetup();
    $save = app(SaveSailing::class);

    expect($save($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['boat']->id, assistantIds: [$setup['razak']->id]))->refusal)->toBe('in_charge_required');

    $save($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id, inChargeId: $setup['din']->id));
    $setup['spare']->update(['active' => false]);

    expect($save($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id, inChargeId: $setup['razak']->id))->isRefused())->toBeFalse()
        ->and(TransportRun::query()->sole()->crew->pluck('name')->all())->toBe(['Razak']);
});

test('moving guests to another boat of the same departure keeps the fare, clears the tick and follows the sailing time', function () {
    $setup = sailingSetup();
    $fare = sailingFare($setup['property'], '35.00');
    $setup['departure']->update(['charge_item_id' => $fare->id]);
    $added = app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id, setsTimes: true, leavesAt: '09:30', arrivesAt: '10:15'))->sailing;
    $trip = sailingTrip($setup, $setup['departure']);
    $trip->forceFill(['ticked_at' => now(), 'ticked_by' => $setup['owner']->id])->save();
    $rowsBefore = UnitAddOn::query()->where('reservation_unit_id', $trip->reservation_unit_id)->pluck('id')->all();

    $result = app(MoveBoatTrips::class)($setup['owner'], $setup['property'], [$trip->id], $added->id);
    $trip->refresh();

    expect($result->isRefused())->toBeFalse()
        ->and($trip->transport_run_id)->toBe($added->id)
        ->and($trip->transport_departure_id)->toBe($setup['departure']->id)
        ->and($trip->ticked_at)->toBeNull()
        ->and($trip->reservationUnit->arrival_time)->toBe('10:15:00')
        ->and(UnitAddOn::query()->where('reservation_unit_id', $trip->reservation_unit_id)->pluck('id')->all())->toBe($rowsBefore)
        ->and($rowsBefore)->not->toBeEmpty()
        ->and(Activity::query()->where('event', 'reservation.boat_trip_moved')->count())->toBe(1);

    // Back to the main sailing: no sailing id, and the unit takes the main sailing's time.
    $back = app(MoveBoatTrips::class)($setup['owner'], $setup['property'], [$trip->id], null, $setup['departure']->id);

    expect($back->isRefused())->toBeFalse()
        ->and($trip->refresh()->transport_run_id)->toBeNull()
        ->and($trip->reservationUnit->arrival_time)->toBe('09:45:00');
});

test('moving guests to another departure changes the fare through SetBoatTrip and puts them on its main sailing', function () {
    $setup = sailingSetup();
    $cheap = sailingFare($setup['property'], '35.00');
    $dear = sailingFare($setup['property'], '50.00');
    $setup['departure']->update(['charge_item_id' => $cheap->id]);
    $setup['other']->update(['charge_item_id' => $dear->id]);
    $trip = sailingTrip($setup, $setup['departure']);

    $result = app(MoveBoatTrips::class)($setup['owner'], $setup['property'], [$trip->id], null, $setup['other']->id);
    $trip->refresh();
    $rows = UnitAddOn::query()->where('reservation_unit_id', $trip->reservation_unit_id)->get();

    expect($result->isRefused())->toBeFalse()
        ->and($trip->transport_departure_id)->toBe($setup['other']->id)
        ->and($trip->transport_run_id)->toBeNull()
        ->and($trip->reservationUnit->arrival_time)->toBe('11:45:00')
        ->and($rows->pluck('charge_item_id')->unique()->all())->toBe([$dear->id]);
});

test('a move is all or nothing and names the room that is refused', function () {
    $setup = sailingSetup();
    $added = app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id))->sailing;
    $good = sailingTrip($setup, $setup['departure']);
    $bad = sailingTrip($setup, $setup['departure']);
    $bad->reservationUnit->update(['arrival_date' => '2026-10-21']);

    expect(app(MoveBoatTrips::class)($setup['owner'], $setup['property'], [$good->id, $bad->id], $added->id)->refusal)->toBe('target_mismatch')
        ->and($good->refresh()->transport_run_id)->toBeNull();

    $bad->reservationUnit->update(['arrival_date' => '2026-10-20']);
    $setup['other']->update(['active' => false]);
    $result = app(MoveBoatTrips::class)($setup['owner'], $setup['property'], [$good->id, $bad->id], null, $setup['other']->id);

    expect($result->refusal)->toBe('departure_not_found')
        ->and($result->unitLabel)->not->toBeNull()
        ->and($good->refresh()->transport_departure_id)->toBe($setup['departure']->id)
        ->and(app(MoveBoatTrips::class)($setup['owner'], $setup['property'], [$good->id], $added->id + 999)->refusal)->toBe('sailing_not_found');
});

test('a sailing time moves the unit times of its trips, and a timetable change leaves them alone', function () {
    $setup = sailingSetup();
    $onMain = sailingTrip($setup, $setup['departure']);
    $added = app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id))->sailing;
    $onAdded = sailingTrip($setup, $setup['departure']);
    $onAdded->update(['transport_run_id' => $added->id]);
    $checkedIn = sailingTrip($setup, $setup['departure']);

    $result = app(SaveSailing::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(
        boatId: $setup['boat']->id,
        inChargeId: $setup['din']->id,
        assistantIds: [$setup['razak']->id],
        setsTimes: true,
        leavesAt: '09:15',
        arrivesAt: '10:00',
    ));

    expect($result->isRefused())->toBeFalse()
        ->and($onMain->reservationUnit->refresh()->arrival_time)->toBe('10:00:00')
        ->and($checkedIn->reservationUnit->refresh()->arrival_time)->toBe('10:00:00')
        ->and($onAdded->reservationUnit->refresh()->arrival_time)->toBe('09:45:00')
        ->and(sailingMain($setup)->timeChanged)->toBeTrue()
        ->and(app(SailingLabels::class)->times(sailingMain($setup)))->toBe('09:15 Kuala Besut jetty → 10:00 (changed)');

    // The timetable moves to 09:50: the added boat (no time of its own) follows, the main sailing (own time) does not.
    app(UpdateBoatDeparture::class)($setup['owner'], $setup['departure'], [
        'direction' => 'in', 'leaves_at' => '09:05', 'arrives_at' => '09:50', 'pickup_point' => 'Kuala Besut jetty', 'seats' => 20, 'charge_item_id' => null, 'default_boat_id' => $setup['boat']->id, 'active' => true,
    ]);

    expect($onMain->reservationUnit->refresh()->arrival_time)->toBe('10:00:00')
        ->and($onAdded->reservationUnit->refresh()->arrival_time)->toBe('09:50:00');

    // Back to the timetable through Default: the guests of the main sailing take the timetable time again.
    $reset = app(ResetDepartureDate::class)($setup['owner'], $setup['departure'], $setup['date']);

    expect($reset->refusal)->toBe('sailing_has_guests');

    $onAdded->update(['transport_run_id' => null]);

    expect(app(ResetDepartureDate::class)($setup['owner'], $setup['departure'], $setup['date'])->isRefused())->toBeFalse()
        ->and($onMain->reservationUnit->refresh()->arrival_time)->toBe('09:50:00');
});

test('times that are not in order are refused', function () {
    $setup = sailingSetup();

    $result = app(SaveSailing::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['boat']->id, setsTimes: true, leavesAt: '10:00', arrivesAt: '09:30'));

    expect($result->refusal)->toBe('times_invalid')->and(TransportRun::query()->count())->toBe(0);
});

test('the seat limit of a departure is the total of its sailings, or none when any sailing has none', function () {
    $setup = sailingSetup();
    $dates = app(DateSailings::class);
    $seats = app(BoatSeats::class);
    $limit = fn () => $seats->limitsForDate($setup['property'], $setup['date'], [$setup['departure']->id, $setup['other']->id]);

    // Main with a boat of 12 seats; the other departure has no boat, so its own seats (20).
    expect($limit())->toBe([$setup['departure']->id => 12, $setup['other']->id => 20]);

    app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id));

    expect($limit()[$setup['departure']->id])->toBe(20);

    // A boat with no seats takes the departure's 20 seats.
    $setup['spare']->update(['seats' => null]);

    expect($limit()[$setup['departure']->id])->toBe(32);

    // A departure with no seats and boats with none has no limit.
    $setup['departure']->update(['seats' => null]);
    $setup['boat']->update(['seats' => null]);

    expect($limit()[$setup['departure']->id])->toBeNull()
        ->and($dates->forDate($setup['property'], $setup['date'], [$setup['departure']->id])[$setup['departure']->id][1]->seats)->toBeNull();
});

test('the manifest has a section per sailing, with its own seats', function () {
    $setup = sailingSetup();
    $added = app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id, inChargeId: $setup['razak']->id))->sailing;
    sailingTrip($setup, $setup['departure']);
    $moved = sailingTrip($setup, $setup['departure'], ['adults' => 3]);
    $moved->update(['transport_run_id' => $added->id]);
    sailingTrip($setup, $setup['other']);
    $report = app(BoatManifestReport::class);
    $filters = new ReportFilters(from: '2026-10-20', to: '2026-10-20', direction: TransportDirection::In);

    $rows = $report->rows($setup['property'], $filters);
    $sections = $report->sections($rows, $filters);

    expect($rows)->toHaveCount(3)
        ->and(array_map(fn ($section) => [$section->title, $section->subtotal], $sections))->toBe([
            ['09:00 Kuala Besut jetty → 09:45 · MV Sand Bay 1 · Din (in charge), Razak', '2 / 12 seats'],
            ['09:00 Kuala Besut jetty → 09:45 · MV Sand Bay 2 · Razak (in charge)', '3 / 8 seats'],
            ['11:00 Kuala Besut jetty → 11:45', '2 / 20 seats'],
        ])
        ->and(collect($rows)->pluck('boat')->all())->toBe(['MV Sand Bay 1', 'MV Sand Bay 2', null])
        ->and(collect($rows)->pluck('crew')->all())->toBe(['Din (in charge), Razak', 'Razak (in charge)', null]);
});

test('the database refuses a job with a departure, a guest sailing with no direction and a second one in charge', function () {
    $setup = sailingSetup();
    $sailing = TransportRun::factory()->forDeparture($setup['departure'])->create();

    $insert = fn (array $row) => fn () => DB::transaction(fn () => DB::table('transport_runs')->insert([...$row, 'property_id' => $setup['property']->id, 'mode' => 'boat', 'date' => '2026-10-20', 'created_at' => now(), 'updated_at' => now()]));

    expect($insert(['kind' => 'job', 'job_type' => 'diesel', 'transport_departure_id' => $setup['departure']->id, 'leaves_at' => '08:00']))->toThrow(Exception::class)
        ->and($insert(['kind' => 'guests', 'transport_departure_id' => $setup['departure']->id]))->toThrow(Exception::class)
        ->and($insert(['kind' => 'guests', 'direction' => 'in', 'leaves_at' => '09:00', 'arrives_at' => '08:00', 'transport_departure_id' => $setup['departure']->id]))->toThrow(Exception::class);

    $sailing->crew()->attach($setup['din']->id, ['in_charge' => true]);

    expect(fn () => DB::transaction(fn () => $sailing->crew()->attach($setup['razak']->id, ['in_charge' => true])))->toThrow(Exception::class);
});

test('a cancelled sailing is left out of the printed sheet, and an empty sailing still prints with its crew', function () {
    $setup = sailingSetup();
    TransportRun::factory()->forDeparture($setup['other'])->cancelled()->create(['date' => '2026-10-20']);
    app(AddSailingBoat::class)($setup['owner'], $setup['departure'], $setup['date'], new SailingData(boatId: $setup['spare']->id, inChargeId: $setup['razak']->id));
    $filters = new ReportFilters(from: '2026-10-20', to: '2026-10-20', direction: TransportDirection::In);

    $data = app(BoatManifestReport::class)->printData($setup['property'], $filters, []);

    expect(collect($data['sections'])->map(fn (array $section): array => [$section['heading'], $section['boat'], collect($section['crew'])->pluck('name')->all()])->all())->toBe([
        ['0900', 'MV Sand Bay 1', ['Din', 'Razak']],
        ['0900', 'MV Sand Bay 2', ['Razak']],
        ['CHARTER', 'Charter', []],
        ['OWN BOAT', 'Own boat', []],
        ['BOAT JOBS', null, []],
    ]);
});

test('a van run is not a boat extra trip: the board leaves it out, and boats cannot remove it or take trips onto it', function () {
    $setup = sailingSetup();
    $van = TransportVehicle::factory()->for($setup['property'])->create(['mode' => TransportMode::Road, 'name' => 'Van 1']);
    $vanRun = TransportRun::factory()->create([
        'property_id' => $setup['property']->id,
        'mode' => TransportMode::Road,
        'transport_departure_id' => null,
        'leaves_at' => '10:00:00',
        'vehicle_id' => $van->id,
    ]);
    $trip = sailingTrip($setup, $setup['departure']);

    expect(app(DateSailings::class)->extras($setup['property'], $setup['date']))->toBe([])
        ->and(app(RemoveSailing::class)($setup['owner'], $vanRun)->refusal)->toBe('sailing_not_found')
        ->and(app(MoveBoatTrips::class)($setup['owner'], $setup['property'], [$trip->id], $vanRun->id)->refusal)->toBe('sailing_not_found')
        ->and($vanRun->fresh())->not->toBeNull()
        ->and($trip->fresh()->transport_run_id)->toBeNull();
});

test('a boat and crew typed by name are added or reused when the sailing saves, and a refused save adds nothing', function () {
    $setup = sailingSetup();
    $code = $setup['property']->code;
    $this->actingAs($setup['owner']);

    $this->put(route('boats.sailings.save', $code), [
        'boat_departure_id' => $setup['departure']->id,
        'date' => '2026-10-20',
        'boat_name' => 'Pump boat Kassim',
        'boat_registration' => 'SA10716',
        'boat_seats' => 6,
        'in_charge_name' => 'Kassim',
        'in_charge_phone' => '019 876 5432',
        'assistant_names' => ['din', 'Ah Hock'],
        'assistant_ids' => [],
    ])->assertSessionHasNoErrors();

    $boat = TransportVehicle::query()->where('name', 'Pump boat Kassim')->sole();
    $sailing = TransportRun::query()->sole();
    $crew = $sailing->crew->mapWithKeys(fn (TransportCrewMember $member): array => [$member->name => (bool) $member->pivot->in_charge])->sortKeys()->all();

    expect([$boat->mode, $boat->registration, $boat->seats])->toBe([TransportMode::Boat, 'SA10716', 6])
        ->and($sailing->vehicle_id)->toBe($boat->id)
        ->and($crew)->toBe(['Ah Hock' => false, 'Din' => false, 'Kassim' => true])
        ->and(TransportCrewMember::query()->where('name', 'Kassim')->value('phone'))->toBe('+60198765432')
        ->and(TransportCrewMember::query()->count())->toBe(4);

    $this->put(route('boats.sailings.save', $code), ['boat_departure_id' => $setup['departure']->id, 'date' => '2026-10-09', 'boat_name' => 'Late boat', 'in_charge_name' => 'Late skipper', 'assistant_ids' => []])
        ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->post(route('boats.jobs.store', $code), ['date' => '2026-10-20', 'job_type' => 'other', 'leaves_at' => '11:00', 'boat_name' => 'Job boat', 'assistant_ids' => [], 'note' => ''])
        ->assertSessionHasErrors('note');

    expect(TransportVehicle::query()->whereIn('name', ['Late boat', 'Job boat'])->exists())->toBeFalse()
        ->and(TransportCrewMember::query()->where('name', 'Late skipper')->exists())->toBeFalse();
});

test('a boat job can name a new boat and person in charge', function () {
    $setup = sailingSetup();

    $this->actingAs($setup['owner'])->post(route('boats.jobs.store', $setup['property']->code), [
        'date' => '2026-10-20', 'job_type' => 'diesel', 'leaves_at' => '11:00', 'boat_name' => 'Pump boat', 'in_charge_name' => 'Kassim', 'assistant_ids' => [], 'note' => '4 drums',
    ])->assertSessionHasNoErrors();

    $job = TransportRun::query()->sole();

    expect($job->vehicle?->name)->toBe('Pump boat')
        ->and($job->crew->sole()->name)->toBe('Kassim');
});
