<?php

use App\Data\Reports\ArrivalRow;
use App\Data\Reports\ReportFilters;
use App\Enums\DefaultRoleEnum;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;
use App\Models\User;
use App\Services\Reports\ArrivalsReport;
use App\Services\Reservations\ReservationMoney;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
    $this->user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $this->property = $this->user->property;
    PropertySetting::factory()->for($this->property)->create();

    $this->reservation = Reservation::factory()->create(['property_id' => $this->property->id]);
    ReservationUnit::factory()->for($this->reservation)->withNights()->create(['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15']);

    $directBill = TransactionCode::factory()->system(SystemTransactionCode::DirectBillPayment)->create(['property_id' => $this->property->id]);
    $folio = Folio::factory()->master()->create(['property_id' => $this->property->id, 'reservation_id' => $this->reservation->id]);
    FolioLine::factory()->for($folio)->create(['unit_amount' => '1600.00', 'amount' => '1600.00']);
    FolioLine::factory()->for($folio)->create(['kind' => TransactionKind::Tax, 'unit_amount' => '100.00', 'amount' => '100.00']);
    FolioLine::factory()->for($folio)->payment('300.00')->create();
    FolioLine::factory()->for($folio)->payment('1400.00')->create(['transaction_code_id' => $directBill->id]);
    FolioLine::factory()->for(Folio::factory()->voided()->thirdParty()->create(['property_id' => $this->property->id, 'reservation_id' => $this->reservation->id]))
        ->create(['unit_amount' => '999.00', 'amount' => '999.00']);
});

test('the figures split room total, posted charges, real money and the company bill, and skip Voided folios', function () {
    $empty = Reservation::factory()->create(['property_id' => $this->property->id]);

    expect(app(ReservationMoney::class)->forReservations([$this->reservation->id, $empty->id]))->toBe([
        $this->reservation->id => ['room_total' => '300.00', 'charged' => '1700.00', 'paid' => '300.00', 'billed' => '1400.00', 'balance' => '0.00'],
        $empty->id => ['room_total' => '0.00', 'charged' => '0.00', 'paid' => '0.00', 'billed' => '0.00', 'balance' => '0.00'],
    ]);
});

test('the list and the arrivals report show the same paid, billed and balance', function () {
    $rows = app(ArrivalsReport::class)->rows($this->property, new ReportFilters('2026-10-12', '2026-10-12'));

    expect(array_map(fn (ArrivalRow $row): array => [$row->total, $row->paid, $row->billed, $row->balance], $rows))
        ->toBe([['1700.00', '300.00', '1400.00', '0.00']]);

    $this->actingAs($this->user)->get(route('reservations.index', ['property' => $this->property->code]))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.total', '300.00')
        ->where('reservations.data.0.paid', '300.00')
        ->where('reservations.data.0.billedToCompany', '1400.00')
        ->where('reservations.data.0.balance', '0.00'));
});
