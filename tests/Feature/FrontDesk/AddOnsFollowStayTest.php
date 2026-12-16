<?php

use App\Actions\FrontDesk\ChangeUnitDates;
use App\Enums\ChargingUnit;
use App\Enums\UnitStatus;
use App\Models\FolioLine;
use App\Models\UnitAddOn;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/StayChangeSetup.php';

function addOnStayChange(array $setup, string $arrival, string $departure, bool $doNotCharge = false)
{
    return app(ChangeUnitDates::class)($setup['owner'], $setup['units'][0]->fresh(), CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure), $doNotCharge);
}

test('a moved stay moves a dated one-off add-on by the same days, and logs it', function () {
    $setup = followStaySetup();
    $cake = followStayAddOn($setup['units'][0], 'Birthday cake', '2026-10-16');

    $result = addOnStayChange($setup, '2026-10-18', '2026-10-21');

    expect($result->isRefused())->toBeFalse()
        ->and($cake->fresh()->service_date->toDateString())->toBe('2026-10-19')
        ->and($result->stayEffects->addOns->moved)->toBe(1)
        ->and(Activity::query()->where('event', 'reservation.unit_dates_changed')->sole()->properties['add_ons_moved'])->toBe(1);
});

test('an add-on whose moved date is outside the new stay stays on its date when that is inside, else it is removed and named', function () {
    $setup = followStaySetup();
    $kept = followStayAddOn($setup['units'][0], 'Birthday cake', '2026-10-17');
    $removed = followStayAddOn($setup['units'][0], 'Welcome fruit', '2026-10-15');

    $result = addOnStayChange($setup, '2026-10-16', '2026-10-17');

    expect($kept->fresh()->service_date->toDateString())->toBe('2026-10-17')
        ->and(UnitAddOn::find($removed->id))->not->toBeNull()
        ->and($removed->fresh()->service_date->toDateString())->toBe('2026-10-16')
        ->and($result->stayEffects->addOns->kept)->toBe(['Birthday cake · 17 Oct']);
});

test('a shorter stay removes the one-off add-ons after the new departure and names them', function () {
    $setup = followStaySetup();
    $cake = followStayAddOn($setup['units'][0], 'Birthday cake', '2026-10-17');
    $onDeparture = followStayAddOn($setup['units'][0], 'Packed lunch', '2026-10-16');

    $result = addOnStayChange($setup, '2026-10-15', '2026-10-16');

    expect(UnitAddOn::find($cake->id))->toBeNull()
        ->and(UnitAddOn::find($onDeparture->id))->not->toBeNull()
        ->and($result->stayEffects->addOns->removed)->toBe(['Birthday cake · 17 Oct'])
        ->and($result->stayEffects->needsCheck())->toBeTrue();
});

test('nightly add-ons, posted add-ons and transfer fares are left to their own rules', function () {
    $setup = followStaySetup();
    $posted = followStayAddOn($setup['units'][0], 'Spa', '2026-10-16');
    $posted->forceFill(['folio_line_id' => FolioLine::factory()->create(['folio_id' => $setup['unitFolio']->id])->id])->save();
    followStayAddOn($setup['units'][0], 'Breakfast', '2026-10-16', ChargingUnit::PerNight);

    $result = addOnStayChange($setup, '2026-10-18', '2026-10-21');

    expect($posted->fresh()->service_date->toDateString())->toBe('2026-10-16')
        ->and($result->stayEffects->addOns->moved)->toBe(0)
        ->and(UnitAddOn::query()->whereHas('chargeItem', fn ($item) => $item->where('name', 'Breakfast'))->whereDate('service_date', '2026-10-16')->exists())->toBeFalse();
});

test('a refused early departure of an in-house guest removes no add-on', function () {
    $setup = followStaySetup(arrival: '2026-10-13', departure: '2026-10-17');
    $setup['units'][0]->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay()])->save();
    $cake = followStayAddOn($setup['units'][0], 'Birthday cake', '2026-10-16');

    $refused = addOnStayChange($setup, '2026-10-13', '2026-10-14', doNotCharge: true);

    expect($refused->refusal)->toBe('reason_required')
        ->and(UnitAddOn::find($cake->id))->not->toBeNull();

    $done = addOnStayChange($setup, '2026-10-13', '2026-10-14');

    expect($done->refusal)->toBeNull()
        ->and(UnitAddOn::find($cake->id))->toBeNull()
        ->and($done->stayEffects->addOns->removed)->toBe(['Birthday cake · 16 Oct']);
});
