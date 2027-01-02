<?php

use App\Actions\Folio\CloseFolio;
use App\Enums\DefaultRoleEnum;
use App\Enums\PermissionEnum;
use App\Models\ArInvoice;
use App\Models\Folio;
use App\Models\Payment;
use App\Models\Trip;
use App\Models\User;

require_once __DIR__.'/../Support/TripPaymentSetup.php';
require_once __DIR__.'/../Support/AgentTripSetup.php';

/**
 * A Finance user of both lodges. The default Finance role handles money but has no `reservations.manage`.
 *
 * @param  array<string, mixed>  $setup
 */
function tfaFinance(array $setup): User
{
    $user = User::factory()->for($setup['sepilok'])->withRole(DefaultRoleEnum::Finance)->create();
    grantKinabatangan($setup, $user, DefaultRoleEnum::Finance);

    return $user;
}

test('Finance previews and records a whole trip payment without managing reservations', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    $finance = tfaFinance($setup);
    $to = ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id];

    expect(DefaultRoleEnum::Finance->permissions())->not->toContain(PermissionEnum::ReservationsManage);

    $this->actingAs($finance)
        ->postJson(route('reservations.trip.payments.quote', $to), ['payment_method_id' => $setup['sepilokCash']->id, 'amount' => '1600.00'])
        ->assertOk()
        ->assertJson(['total' => '1600.00', 'error' => null]);

    $this->actingAs($finance)
        ->post(route('reservations.trip.payments.store', $to), ['payment_method_id' => $setup['sepilokCash']->id, 'amount' => '1600.00', 'idempotency_key' => fake()->uuid()])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Payment::query()->count())->toBe(2)
        ->and(ptBalance($setup, 'sepilok', $sepilokStay))->toBe('0.00')
        ->and(ptBalance($setup, 'kinabatangan', $kinabatanganStay))->toBe('0.00');
});

test('Finance issues, prints and reopens the trip invoice', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = ptSetup();
    $finance = tfaFinance($setup);
    $to = ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id];

    foreach ([['sepilok', $sepilokStay], ['kinabatangan', $kinabatanganStay]] as [$lodge, $stay]) {
        app(CloseFolio::class)($setup['manager'], Folio::factory()->master()->create(['property_id' => $setup[$lodge]->id, 'reservation_id' => $stay->id]));
    }

    $this->actingAs($finance)->post(route('reservations.trip.invoice.store', $to))->assertRedirect();
    expect(Trip::query()->sole()->invoiced_at)->not->toBeNull();

    $this->actingAs($finance)->get(route('reservations.trip.invoice.show', $to))->assertOk()->assertHeader('content-type', 'application/pdf');

    $this->actingAs($finance)->post(route('reservations.trip.invoice.reopen', $to))->assertRedirect();
    expect(Trip::query()->sole()->invoiced_at)->toBeNull();
});

test('Finance settles an agent trip to the city ledger', function () {
    [$setup, $lead] = stSetup();

    $this->actingAs(tfaFinance($setup))
        ->post(route('reservations.trip.settle', ['property' => $setup['sepilok']->code, 'reservation' => $lead->reservation_id]))
        ->assertRedirect();

    expect((string) ArInvoice::query()->sole()->amount)->toBe('800.00');
});

test('a user who only views reservations has no trip money action', function (string $method, string $route) {
    [$setup, $sepilokStay] = ptSetup();
    $viewer = User::factory()->for($setup['sepilok'])->withPermissions([PermissionEnum::ReservationsView])->create();

    $this->actingAs($viewer)
        ->{$method}(route($route, ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]))
        ->assertForbidden();
})->with([
    'preview a payment' => ['post', 'reservations.trip.payments.quote'],
    'record a payment' => ['post', 'reservations.trip.payments.store'],
    'issue the invoice' => ['post', 'reservations.trip.invoice.store'],
    'reopen the invoice' => ['post', 'reservations.trip.invoice.reopen'],
    'print the invoice' => ['get', 'reservations.trip.invoice.show'],
    'settle to City ledger' => ['post', 'reservations.trip.settle'],
]);

test('Finance still cannot add a stay or a day trip to a trip', function (string $route) {
    [$setup, $sepilokStay] = ptSetup();

    $this->actingAs(tfaFinance($setup))
        ->post(route($route, ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]))
        ->assertForbidden();
})->with(['reservations.trip.stays.store', 'reservations.trip.day-trips.store']);
