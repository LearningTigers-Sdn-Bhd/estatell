<?php

use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\ExtendStay;
use App\Actions\FrontDesk\ReinstateUnit;
use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Reservations\ChangeUnitParty;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Reservation;
use App\Models\UnitNight;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PackageSetup.php';

/** @return array{0: array<string, mixed>, 1: Reservation, 2: Reservation} */
function bookedPackage(): array
{
    $setup = packageBookingSetup();
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));

    return [$setup, $result->seller, $result->partners[0]];
}

function cancelLinked(array $setup, object $actor, Reservation $from, Reservation $linked)
{
    return test()->actingAs($actor)->post(route('reservations.package.cancel-linked', [$from->property->code, $from]), ['linked_reservation_id' => $linked->id]);
}

test('the seller cancels the partner stay at the partner lodge with no fee, and it is logged', function () {
    [$setup, $seller, $partner] = bookedPackage();

    cancelLinked($setup, $setup['manager'], $seller, $partner)->assertInertiaFlash('toast.type', 'success');

    expect($partner->refresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and($partner->units()->sole()->status)->toBe(UnitStatus::Cancelled)
        ->and(FolioLine::query()->whereIn('folio_id', Folio::query()->where('reservation_id', $partner->id)->select('id'))->exists())->toBeFalse()
        ->and($seller->refresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(Activity::query()->where('event', 'package.linked_stay_cancelled')->sole()->subject_id)->toBe($seller->id)
        ->and(Activity::query()->where('event', 'reservation.cancelled')->sole()->subject_id)->toBe($partner->id);
});

test('the selling stay cannot be cancelled from a partner', function () {
    [$setup, $seller, $partner] = bookedPackage();

    cancelLinked($setup, $setup['manager'], $partner, $seller)->assertInertiaFlash('toast.message', 'Cancel the selling stay in its own Cancel reservation dialog.');

    expect($seller->refresh()->status)->toBe(ReservationStatus::Confirmed);
});

test('staff without manage rights at the partner lodge are refused', function () {
    [$setup, $seller, $partner] = bookedPackage();

    cancelLinked($setup, $setup['kinabatanganOwner'], $seller, $partner)->assertInertiaFlash('toast.type', 'error');

    expect($partner->refresh()->status)->toBe(ReservationStatus::Confirmed);
});

test('a reservation of another package is not linked, and a cancelled stay has nothing to cancel', function () {
    [$setup, $seller, $partner] = bookedPackage();
    $other = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup))->partners[0];

    cancelLinked($setup, $setup['manager'], $seller, $other)->assertInertiaFlash('toast.type', 'error');
    expect($other->refresh()->status)->toBe(ReservationStatus::Confirmed);

    cancelLinked($setup, $setup['manager'], $seller, $partner)->assertInertiaFlash('toast.type', 'success');
    cancelLinked($setup, $setup['manager'], $seller, $partner)->assertInertiaFlash('toast.message', 'That stay has no confirmed room left to cancel.');
});

test('the package card hides Cancel once the partner stay is in house', function () {
    [$setup, $seller, $partner] = bookedPackage();
    $partner->forceFill(['status' => ReservationStatus::InHouse])->save();

    $this->actingAs($setup['manager'])->get(route('reservations.show', [$setup['kinabatangan']->code, $seller]))
        ->assertInertia(fn ($page) => $page->where('package.stays.1.canCancel', false));
});

test('the package card offers Cancel only on a live partner stay the user can open', function () {
    [$setup, $seller, $partner] = bookedPackage();

    $this->actingAs($setup['manager'])->get(route('reservations.show', [$setup['kinabatangan']->code, $seller]))
        ->assertInertia(fn ($page) => $page->where('package.stays.1.canCancel', true)->where('package.stays.2.canCancel', false));
    $this->actingAs($setup['frontDesk'])->get(route('reservations.show', [$setup['sepilok']->code, $partner]))
        ->assertInertia(fn ($page) => $page->where('package.stays.2.canCancel', false));
});

test('a cancelled partner stay is reinstated, and its dates change, at 0.00 with no rates on the partner plan', function () {
    [$setup, $seller, $partner] = bookedPackage();
    cancelLinked($setup, $setup['manager'], $seller, $partner);
    $unit = $partner->units()->sole();

    $reinstated = app(ReinstateUnit::class)($setup['manager'], $unit->refresh(), 'Booked by mistake');
    $moved = app(ChangeUnitDates::class)($setup['manager'], $unit->refresh(), CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-10-24'));

    expect($reinstated->isRefused())->toBeFalse()
        ->and($moved->isRefused())->toBeFalse()
        ->and($unit->refresh()->status)->toBe(UnitStatus::Confirmed)
        ->and(UnitNight::query()->where('reservation_unit_id', $unit->id)->pluck('amount')->all())->toBe(['0.00', '0.00', '0.00']);
});

test('a partner stay is extended and its party changed at 0.00 with no rates on the partner plan', function () {
    [$setup, , $partner] = bookedPackage();
    $unit = $partner->units()->sole();

    $extended = app(ExtendStay::class)($setup['manager'], $unit, $unit->departure_date->addDay());
    $party = app(ChangeUnitParty::class)($setup['manager'], $unit->refresh(), 1, [8]);

    expect($extended->isRefused())->toBeFalse()
        ->and($party->isRefused())->toBeFalse()
        ->and(UnitNight::query()->where('reservation_unit_id', $unit->id)->pluck('amount')->unique()->values()->all())->toBe(['0.00']);
});
