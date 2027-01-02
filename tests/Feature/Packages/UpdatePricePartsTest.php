<?php

use App\Enums\DefaultRoleEnum;
use App\Enums\FolioStatus;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Reservation;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PricePartsSetup.php';

/** A 2-night package booked with no parts; the parts are added to its Pricing tab afterwards. */
function bookedBeforeParts(int $nights = 2): array
{
    $setup = pricePartsSetup($nights);
    $parts = $setup['price']->partAmounts()->get();
    $setup['price']->partAmounts()->delete();
    $unit = bookPriceParts($setup);
    $setup['price']->partAmounts()->createMany($parts->map->only(['rate_plan_part_id', 'amount'])->all());

    return [...$setup, 'unit' => $unit];
}

function partsUpdateUrl(array $setup, Reservation $reservation, string $route = 'reservations.price-parts'): string
{
    return route($route, [$setup['property']->code, $reservation]);
}

test('the preview shows each total now and after, and charged and open nights take the new split', function () {
    $setup = bookedBeforeParts();
    $unit = $setup['unit'];
    expect(postPriceParts($setup, $unit, 1)['tax'])->toBe('148.24');

    $this->actingAs($setup['owner'])->postJson(partsUpdateUrl($setup, $unit->reservation, 'reservations.price-parts.preview'))
        ->assertOk()
        ->assertJson(['difference' => '-211.52', 'rows' => [['note' => null, 'refused' => false, 'charged' => true, 'oldTotal' => '4002.52', 'newTotal' => '3791.00', 'parts' => ['Other tours' => '2644.04']]]]);

    $this->post(partsUpdateUrl($setup, $unit->reservation), ['reason' => 'Tours by others', 'difference' => '-211.52'])->assertSessionHasNoErrors();

    expect(chargedPriceParts($setup, $unit))->toBe(['room' => '531.00', 'parts' => ['Other tours' => '1322.02'], 'tax' => '42.48', 'total' => '1895.50'])
        ->and(postPriceParts($setup, $unit))->toBe(['room' => '1062.00', 'parts' => ['Other tours' => '2644.04'], 'tax' => '84.96', 'total' => '3791.00'])
        ->and($unit->nights()->sum('amount'))->toBe('3706.04')
        ->and(Activity::query()->where('event', 'reservation.price_parts_updated')->sole()->properties['reason'])->toBe('Tours by others');

    $this->post(partsUpdateUrl($setup, $unit->reservation), ['reason' => 'Again', 'difference' => '0.00'])->assertSessionHasErrors('form');
});

test('a closed folio is refused and never changed', function () {
    $setup = bookedBeforeParts(1);
    $unit = $setup['unit'];
    postPriceParts($setup, $unit);
    Folio::query()->where('reservation_id', $unit->reservation_id)->update(['status' => FolioStatus::Closed]);
    $lines = FolioLine::query()->count();

    $this->actingAs($setup['owner'])->postJson(partsUpdateUrl($setup, $unit->reservation, 'reservations.price-parts.preview'))
        ->assertJson(['difference' => null, 'rows' => [['refused' => true]]]);
    $this->post(partsUpdateUrl($setup, $unit->reservation), ['reason' => 'x', 'difference' => '-211.52'])->assertSessionHasErrors('form');

    expect(FolioLine::query()->count())->toBe($lines);
});

test('a total that changed since the preview writes nothing', function () {
    $setup = bookedBeforeParts(1);

    $this->actingAs($setup['owner'])->post(partsUpdateUrl($setup, $setup['unit']->reservation), ['reason' => 'x', 'difference' => '-1.00'])->assertSessionHasErrors('form');

    expect(bookedParts($setup['unit']))->toBe([]);
});

test('it needs the change price permission', function () {
    $setup = bookedBeforeParts(1);
    $housekeeper = User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create(['property_id' => $setup['property']->id]);

    $this->actingAs($housekeeper)->post(partsUpdateUrl($setup, $setup['unit']->reservation), ['reason' => 'x', 'difference' => '0'])->assertForbidden();
});
