<?php

use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\UnitStayResult;
use App\Enums\UnitStatus;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\UnitActionPreview;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/PastStaySetup.php';

/**
 * The past stay setup (business date 14 Oct, 100.00 a night) in Kuala Lumpur time and a Confirmed unit booked 14 → 15 Oct
 * at an overridden 111.12, in room 101. The guest really came a day or two earlier.
 *
 * @return array{0: array<string, mixed>, 1: ReservationUnit}
 */
function arrivedEarlierSetup(string $departure = '2026-10-15'): array
{
    $setup = pastStaySetup();
    $setup['property']->settings()->update(['time_zone' => 'Asia/Kuala_Lumpur', 'card_required_for_check_in' => false]);
    setPermissionsTeamId($setup['property']->id);
    $unit = pastStayUnit($setup, '2026-10-14', $departure);
    $unit->nights()->update(['base_amount' => '111.12', 'amount' => '111.12']);

    return [$setup, $unit];
}

/**
 * @return array<string, string>
 */
function arrivedEarlierNights(ReservationUnit $unit): array
{
    return $unit->nights()->orderBy('date')->get()->mapWithKeys(fn ($night): array => [$night->date->toDateString() => $night->amount.'@'.$night->room_id])->all();
}

function arrivedEarlierUser(array $setup): User
{
    return User::factory()->for($setup['property'])->withPermissions(['front-desk.check-in', 'reservations.view', 'reservations.manage'])->create();
}

test('a guest who came yesterday is moved back a day with the booked price and room, then checked in for that night', function () {
    [$setup, $unit] = arrivedEarlierSetup();
    $user = arrivedEarlierUser($setup);
    $key = ['property' => $setup['property'], 'reservation' => $unit->reservation_id, 'unit' => $unit->id];
    $room = $setup['rooms'][0]->id;

    $this->actingAs($user)
        ->put(route('reservations.units.dates', $key), ['arrival_date' => '2026-10-13', 'departure_date' => '2026-10-14'])
        ->assertSessionHasNoErrors();

    $unit->refresh();

    expect($unit->arrival_date->toDateString())->toBe('2026-10-13')
        ->and($unit->departure_date->toDateString())->toBe('2026-10-14')
        ->and(arrivedEarlierNights($unit))->toBe(['2026-10-13' => '111.12@'.$room]);

    $this->actingAs($user)
        ->post(route('reservations.units.check-in', $key), ['ended_stay_choice' => 'arrived_last_night', 'arrived_at' => '15:00'])
        ->assertSessionHasNoErrors();

    $line = FolioLine::query()->where('idempotency_key', 'like', 'night:%')->whereNull('parent_line_id')->sole();

    expect($unit->refresh()->status)->toBe(UnitStatus::CheckedIn)
        ->and($line->service_date->toDateString())->toBe('2026-10-13')
        ->and($line->amount)->toBe('111.12');
});

test('a guest who came yesterday and stays on keeps the booked nights and gets last night at the booked price', function () {
    [$setup, $unit] = arrivedEarlierSetup();

    $result = app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-15'), allowArrivedEarlier: true);
    $room = $setup['rooms'][0]->id;

    expect($result->isRefused())->toBeFalse()
        ->and(arrivedEarlierNights($unit))->toBe(['2026-10-13' => '111.12@'.$room, '2026-10-14' => '111.12@'.$room]);
});

test('a unit already moved back a day can move back one more day, and keeps its stay', function () {
    [$setup, $unit] = arrivedEarlierSetup();
    $room = $setup['rooms'][0]->id;

    app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-14'), allowArrivedEarlier: true);
    $result = app(ChangeUnitDates::class)($setup['user'], $unit->refresh(), CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-15'), allowArrivedEarlier: true);

    expect($result->isRefused())->toBeFalse()
        ->and(arrivedEarlierNights($unit))->toBe(['2026-10-12' => '111.12@'.$room, '2026-10-13' => '111.12@'.$room, '2026-10-14' => '100.00@'.$room]);
});

test('without the staff flag, an earlier arrival is still refused, so channel changes and stay moves never move into the past', function () {
    [$setup, $unit] = arrivedEarlierSetup();

    $result = app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-14'));

    expect($result->refusal)->toBe(UnitStayResult::REFUSAL_ARRIVAL_IN_PAST)
        ->and($unit->refresh()->arrival_date->toDateString())->toBe('2026-10-14');
});

test('a room taken last night leaves that night without a room and counts it', function () {
    [$setup, $unit] = arrivedEarlierSetup();
    pastStayUnit($setup, '2026-10-13', '2026-10-14');

    $result = app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-14'), allowArrivedEarlier: true);

    expect($result->isRefused())->toBeFalse()
        ->and($result->unassignedNights)->toBe(1)
        ->and(arrivedEarlierNights($unit))->toBe(['2026-10-13' => '111.12@']);
});

test('two days back for a guest who left today moves both nights at the booked price and checks in for both', function () {
    [$setup, $unit] = arrivedEarlierSetup();
    $user = arrivedEarlierUser($setup);
    $key = ['property' => $setup['property'], 'reservation' => $unit->reservation_id, 'unit' => $unit->id];
    $room = $setup['rooms'][0]->id;

    $this->actingAs($user)
        ->put(route('reservations.units.dates', $key), ['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-14'])
        ->assertSessionHasNoErrors();

    expect(arrivedEarlierNights($unit))->toBe(['2026-10-12' => '111.12@'.$room, '2026-10-13' => '111.12@'.$room]);

    $this->actingAs($user)
        ->post(route('reservations.units.check-in', $key), ['ended_stay_choice' => 'arrived_last_night', 'arrived_at' => '15:00'])
        ->assertSessionHasNoErrors();

    $lines = FolioLine::query()->where('idempotency_key', 'like', 'night:%')->whereNull('parent_line_id')->orderBy('service_date')->get();

    expect($unit->refresh()->status)->toBe(UnitStatus::CheckedIn)
        ->and($lines->map(fn (FolioLine $line): string => $line->service_date->toDateString().'/'.$line->amount)->all())
        ->toBe(['2026-10-12/111.12', '2026-10-13/111.12']);
});

test('only one or two days back are allowed, only for a Confirmed unit that arrives today, and not for a stay that already ended', function (string $case, string $refusal) {
    [$setup, $unit] = match ($case) {
        'arrives tomorrow' => (function (): array {
            [$setup] = arrivedEarlierSetup();

            return [$setup, pastStayUnit($setup, '2026-10-15', '2026-10-16')];
        })(),
        'checked in' => (function (): array {
            [$setup, $unit] = arrivedEarlierSetup();
            $unit->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

            return [$setup, $unit];
        })(),
        default => arrivedEarlierSetup(),
    };
    [$arrival, $departure] = match ($case) {
        'three days back' => ['2026-10-11', $unit->departure_date->toDateString()],
        'ended before today' => ['2026-10-12', '2026-10-13'],
        default => ['2026-10-13', $unit->departure_date->toDateString()],
    };
    $before = arrivedEarlierNights($unit);

    $result = app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure), allowArrivedEarlier: true);

    expect($result->refusal)->toBe($refusal)
        ->and(arrivedEarlierNights($unit))->toBe($before);
})->with([
    ['three days back', UnitStayResult::REFUSAL_ARRIVAL_IN_PAST],
    ['ended before today', UnitStayResult::REFUSAL_ENDED_BEFORE_TODAY],
    ['arrives tomorrow', UnitStayResult::REFUSAL_ARRIVAL_IN_PAST],
    ['checked in', UnitStayResult::REFUSAL_ARRIVAL_LOCKED],
]);

test('the preview prices the earlier nights at the booked price and refuses three days back or a stay that ended', function () {
    [$setup, $unit] = arrivedEarlierSetup();
    $preview = app(UnitActionPreview::class);

    $yesterday = $preview->dates($unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-14'), allowArrivedEarlier: true);
    $twoDays = $preview->dates($unit, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14'), allowArrivedEarlier: true);
    $threeDays = $preview->dates($unit, CarbonImmutable::parse('2026-10-11'), CarbonImmutable::parse('2026-10-14'), allowArrivedEarlier: true);
    $ended = $preview->dates($unit, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-13'), allowArrivedEarlier: true);

    expect($yesterday->arrivedEarlier)->toBeTrue()
        ->and($yesterday->newTotal)->toBe('111.12')
        ->and($twoDays->arrivedEarlier)->toBeTrue()
        ->and($twoDays->newTotal)->toBe('222.24')
        ->and($twoDays->error)->toBeNull()
        ->and($threeDays->error)->toBe(__('Arrival cannot be before the business date.'))
        ->and($ended->error)->toBe(__('This stay ended before the business date. Enter it as a Past stay instead.'));
});
