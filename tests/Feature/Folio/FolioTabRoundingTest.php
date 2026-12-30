<?php

use App\Actions\Folio\PostAdjustment;
use App\Actions\Folio\PostRounding;
use App\Enums\DefaultRoleEnum;
use App\Enums\FolioStatus;
use App\Enums\SystemTransactionCode;
use App\Models\BusinessDate;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\TransactionCode;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A live property with an open business date, an owner and a Master folio that has `$left` to pay.
 *
 * @return array{user: User, reservation: Reservation, folio: Folio}
 */
function roundingTabSetup(string $left = '0.01'): array
{
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $property = $user->property;
    $property->forceFill(['status' => 'live'])->save();
    PropertySetting::factory()->for($property)->create();
    BusinessDate::factory()->create(['property_id' => $property->id]);

    foreach ([SystemTransactionCode::Rounding, SystemTransactionCode::Adjustment] as $code) {
        TransactionCode::factory()->system($code)->create(['property_id' => $property->id]);
    }

    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $folio = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    app(PostAdjustment::class)($user, $folio, $left, 'Left over', 'test:left-over');

    return ['user' => $user, 'reservation' => $reservation, 'folio' => $folio];
}

function roundingTabUrl(array $setup, string $route, array $extra = []): string
{
    return route($route, ['property' => $setup['user']->property->code, 'reservation' => $setup['reservation']->id, 'folio' => $setup['folio']->id, ...$extra]);
}

test('the folio tab offers the rounding that clears what is left', function (string $left, ?string $suggested) {
    $setup = roundingTabSetup($left);

    $this->actingAs($setup['user'])
        ->get(roundingTabUrl($setup, 'reservations.folio'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('folio.canPostRounding', true)
            ->where('folio.suggestedRounding', $suggested));
})->with([
    'one sen owed' => ['0.01', '-0.01'],
    'one sen in credit' => ['-0.01', '0.01'],
    'more than a rounding' => ['0.06', null],
]);

test('staff post a rounding, see it as a row and remove it', function () {
    $setup = roundingTabSetup();

    $this->actingAs($setup['user'])
        ->post(roundingTabUrl($setup, 'reservations.folios.rounding.store'), ['amount' => '-0.01'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rounding of -0.01 posted.']);

    $line = FolioLine::query()->where('amount', '-0.01')->sole();

    $this->get(roundingTabUrl($setup, 'reservations.folio'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('folio.balance', '0.00')
            ->where('folio.canPostRounding', false)
            ->where('folio.suggestedRounding', null)
            ->where('folio.rows.0.actions', [])
            ->where('folio.rows.1.lineId', $line->id)
            ->where('folio.rows.1.actions', ['remove_rounding']));

    $this->delete(roundingTabUrl($setup, 'reservations.folios.rounding.destroy', ['line' => $line->id]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rounding removed.']);

    $this->get(roundingTabUrl($setup, 'reservations.folio'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('folio.balance', '0.01')
            ->where('folio.canPostRounding', true)
            ->where('folio.rows.1.actions', []));
});

test('a refused amount goes back to the amount field', function () {
    $setup = roundingTabSetup();

    $this->actingAs($setup['user'])
        ->post(roundingTabUrl($setup, 'reservations.folios.rounding.store'), ['amount' => '0.06'])
        ->assertSessionHasErrors(['amount' => 'Enter an amount from -0.05 to 0.05, but not 0.']);

    expect($setup['folio']->lines()->count())->toBe(1);
});

test('staff without the discount permission cannot post or remove a rounding', function () {
    $setup = roundingTabSetup();
    $line = app(PostRounding::class)($setup['user'], $setup['folio'], '-0.01')->line();
    $housekeeper = User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create(['property_id' => $setup['user']->property_id]);

    $this->actingAs($housekeeper);
    $this->post(roundingTabUrl($setup, 'reservations.folios.rounding.store'), ['amount' => '-0.01'])->assertForbidden();
    $this->delete(roundingTabUrl($setup, 'reservations.folios.rounding.destroy', ['line' => $line->id]))->assertForbidden();

    expect($setup['folio']->lines()->count())->toBe(2);
});

test('a folio or line of another reservation is not found', function () {
    $setup = roundingTabSetup();
    $line = app(PostRounding::class)($setup['user'], $setup['folio'], '-0.01')->line();
    $other = Reservation::factory()->create(['property_id' => $setup['user']->property_id]);
    $otherFolio = Folio::factory()->master()->create(['property_id' => $setup['user']->property_id, 'reservation_id' => $other->id]);

    $this->actingAs($setup['user']);
    $this->post(roundingTabUrl($setup, 'reservations.folios.rounding.store', ['folio' => $otherFolio->id]), ['amount' => '-0.01'])->assertNotFound();
    $this->delete(roundingTabUrl($setup, 'reservations.folios.rounding.destroy', ['folio' => $otherFolio->id, 'line' => $line->id]))->assertNotFound();
});

test('a closed folio offers no rounding', function () {
    $setup = roundingTabSetup();
    app(PostRounding::class)($setup['user'], $setup['folio'], '-0.01');
    $setup['folio']->forceFill(['status' => FolioStatus::Closed])->save();

    $this->actingAs($setup['user'])
        ->get(roundingTabUrl($setup, 'reservations.folio'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('folio.canPostRounding', false)
            ->where('folio.rows.1.actions', []));
});
