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
 * at an overridden 111.12, in room 101. The guest really came on 13 Oct.
 *
 * @return array{0: array<string, mixed>, 1: ReservationUnit}
 */
function arrivedYesterdaySetup(string $departure = '2026-10-15'): array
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
function arrivedYesterdayNights(ReservationUnit $unit): array
{
    return $unit->nights()->orderBy('date')->get()->mapWithKeys(fn ($night): array => [$night->date->toDateString() => $night->amount.'@'.$night->room_id])->all();
}

function arrivedYesterdayUser(array $setup): User
{
    return User::factory()->for($setup['property'])->withPermissions(['front-desk.check-in', 'reservations.view', 'reservations.manage'])->create();
}

test('a guest who came yesterday is moved back a day with the booked price and room, then checked in for that night', function () {
    [$setup, $unit] = arrivedYesterdaySetup();
    $user = arrivedYesterdayUser($setup);
    $key = ['property' => $setup['property'], 'reservation' => $unit->reservation_id, 'unit' => $unit->id];
    $room = $setup['rooms'][0]->id;

    $this->actingAs($user)
        ->put(route('reservations.units.dates', $key), ['arrival_date' => '2026-10-13', 'departure_date' => '2026-10-14'])
        ->assertSessionHasNoErrors();

    $unit->refresh();

    expect($unit->arrival_date->toDateString())->toBe('2026-10-13')
        ->and($unit->departure_date->toDateString())->toBe('2026-10-14')
        ->and(arrivedYesterdayNights($unit))->toBe(['2026-10-13' => '111.12@'.$room]);

    $this->actingAs($user)
        ->post(route('reservations.units.check-in', $key), ['ended_stay_choice' => 'arrived_last_night', 'arrived_at' => '15:00'])
        ->assertSessionHasNoErrors();

    $line = FolioLine::query()->where('idempotency_key', 'like', 'night:%')->whereNull('parent_line_id')->sole();

    expect($unit->refresh()->status)->toBe(UnitStatus::CheckedIn)
        ->and($line->service_date->toDateString())->toBe('2026-10-13')
        ->and($line->amount)->toBe('111.12');
});

test('a guest who came yesterday and stays on keeps the booked nights and gets last night at the booked price', function () {
    [$setup, $unit] = arrivedYesterdaySetup();

    $result = app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-15'));
    $room = $setup['rooms'][0]->id;

    expect($result->isRefused())->toBeFalse()
        ->and(arrivedYesterdayNights($unit))->toBe(['2026-10-13' => '111.12@'.$room, '2026-10-14' => '111.12@'.$room]);
});

test('a room taken last night leaves that night without a room and counts it', function () {
    [$setup, $unit] = arrivedYesterdaySetup();
    pastStayUnit($setup, '2026-10-13', '2026-10-14');

    $result = app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-14'));

    expect($result->isRefused())->toBeFalse()
        ->and($result->unassignedNights)->toBe(1)
        ->and(arrivedYesterdayNights($unit))->toBe(['2026-10-13' => '111.12@']);
});

test('only yesterday is allowed, and only for a Confirmed unit that arrives today', function (string $case, string $refusal) {
    [$setup, $unit] = match ($case) {
        'arrives tomorrow' => (function (): array {
            [$setup] = arrivedYesterdaySetup();

            return [$setup, pastStayUnit($setup, '2026-10-15', '2026-10-16')];
        })(),
        'checked in' => (function (): array {
            [$setup, $unit] = arrivedYesterdaySetup();
            $unit->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

            return [$setup, $unit];
        })(),
        default => arrivedYesterdaySetup(),
    };
    $arrival = $case === 'two days back' ? '2026-10-12' : '2026-10-13';
    $before = arrivedYesterdayNights($unit);

    $result = app(ChangeUnitDates::class)($setup['user'], $unit, CarbonImmutable::parse($arrival), $unit->departure_date);

    expect($result->refusal)->toBe($refusal)
        ->and(arrivedYesterdayNights($unit))->toBe($before);
})->with([
    ['two days back', UnitStayResult::REFUSAL_ARRIVAL_IN_PAST],
    ['arrives tomorrow', UnitStayResult::REFUSAL_ARRIVAL_IN_PAST],
    ['checked in', UnitStayResult::REFUSAL_ARRIVAL_LOCKED],
]);

test('the preview flags yesterday with the booked price and refuses an earlier day', function () {
    [$setup, $unit] = arrivedYesterdaySetup();
    $preview = app(UnitActionPreview::class);

    $yesterday = $preview->dates($unit, CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-14'));
    $earlier = $preview->dates($unit, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14'));

    expect($yesterday->arrivedYesterday)->toBeTrue()
        ->and($yesterday->newTotal)->toBe('111.12')
        ->and($yesterday->error)->toBeNull()
        ->and($earlier->arrivedYesterday)->toBeFalse()
        ->and($earlier->error)->toBe(__('Arrival cannot be before the business date.'));
});
