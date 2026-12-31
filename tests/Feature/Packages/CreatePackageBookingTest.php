<?php

use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Packages\PackageBookingResult;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Enums\PackageStayRole;
use App\Enums\PricingBasis;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Models\Reservation;
use App\Models\UnitNight;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PackageSetup.php';

function bookPackage(array $setup, ?PackageBookingData $data = null, ?object $actor = null): PackageBookingResult
{
    return app(CreatePackageBooking::class)($actor ?? $setup['manager'], $setup['kinabatangan'], $data ?? packageBookingData($setup));
}

test('a package books the seller at the fixed package price and the partner at 0.00, linked, with the third-party stay', function () {
    $setup = packageBookingSetup();

    $result = bookPackage($setup);

    expect($result->isRefused())->toBeFalse();

    $seller = $result->seller;
    $partner = $result->partners[0];
    $sellerUnit = $seller->units()->sole();
    $partnerUnit = $partner->units()->sole();

    expect($seller->property_id)->toBe($setup['kinabatangan']->id)
        ->and($sellerUnit->arrival_date->toDateString())->toBe('2026-10-23')
        ->and($sellerUnit->departure_date->toDateString())->toBe('2026-10-25')
        ->and((string) BigDecimal::sum(...UnitNight::query()->where('reservation_unit_id', $sellerUnit->id)->pluck('amount')->all()))->toBe('1400.00')
        ->and($partner->property_id)->toBe($setup['sepilok']->id)
        ->and($partnerUnit->rate_plan_id)->toBe($setup['partnerPlan']->id)
        ->and($partnerUnit->arrival_date->toDateString())->toBe('2026-10-21')
        ->and(UnitNight::query()->where('reservation_unit_id', $partnerUnit->id)->pluck('amount')->all())->toBe(['0.00', '0.00'])
        ->and($partner->notes)->toContain($seller->reference);

    $links = PackageStay::query()->orderBy('leg_order')->get();

    expect($links)->toHaveCount(2)
        ->and($links->pluck('package_group_id')->unique())->toHaveCount(1)
        ->and($links[0]->role)->toBe(PackageStayRole::Partner)
        ->and($links[0]->leg_order)->toBe(2)
        ->and($links[1]->role)->toBe(PackageStayRole::Seller)
        ->and($links->pluck('selling_reservation_id')->unique()->all())->toBe([$seller->id]);

    $external = PackageExternalLeg::query()->sole();

    expect($external->selling_reservation_id)->toBe($seller->id)
        ->and($external->hotel_name)->toBe('Hotel Sixty3')
        ->and($external->confirmation_number)->toBe('H63-889')
        ->and($external->leg_order)->toBe(1);
});

test('the partner gets its own linked copy of the booker and the remarks', function () {
    $setup = packageBookingSetup();

    $partner = bookPackage($setup)->partners[0];
    $booker = $partner->booker;

    expect($booker->property_id)->toBe($setup['sepilok']->id)
        ->and($booker->id)->not->toBe($setup['guest']->id)
        ->and($booker->full_name)->toBe('Anna Weber')
        ->and($booker->nationality_code)->toBe('DE')
        ->and($booker->shared_key)->toBeUuid()->toBe($setup['guest']->fresh()->shared_key)
        ->and($partner->units()->sole()->guests()->pluck('guest_id')->all())->toBe([$booker->id])
        ->and($partner->remarks()->where('kind', 'dietary')->value('body'))->toBe('No pork');
});

test('the booking is logged once on the seller with the quoted total', function () {
    $setup = packageBookingSetup();

    $seller = bookPackage($setup)->seller;
    $log = Activity::query()->where('event', 'package.booked')->sole();

    expect($log->subject_id)->toBe($seller->id)
        ->and($log->properties['quoted_total'])->toBe('1400.00')
        ->and($log->properties['total'])->toBe('1400.00')
        ->and($log->properties['override_reason'])->toBeNull();
});

test('staff may change the package total with a reason, which is logged', function () {
    $setup = packageBookingSetup();

    $seller = bookPackage($setup, packageBookingData($setup, ['overrideTotal' => '1300.00', 'overrideReason' => 'Returning guest']))->seller;
    $log = Activity::query()->where('event', 'package.booked')->sole();

    expect((string) BigDecimal::sum(...UnitNight::query()->where('reservation_unit_id', $seller->units()->sole()->id)->pluck('amount')->all()))->toBe('1300.00')
        ->and($log->properties['quoted_total'])->toBe('1400.00')
        ->and($log->properties['total'])->toBe('1300.00')
        ->and($log->properties['override_reason'])->toBe('Returning guest');
});

test('a changed total without a reason is refused', function () {
    $setup = packageBookingSetup();

    $result = bookPackage($setup, packageBookingData($setup, ['overrideTotal' => '1300.00']));

    expect($result->refusal)->toBe('reason_required')
        ->and(Reservation::query()->exists())->toBeFalse();
});

test('the price stays fixed when the nights are split differently', function () {
    $setup = packageBookingSetup();
    $line = fn (string $lodge): PackageLineInputData => new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2);

    $seller = bookPackage($setup, packageBookingData($setup, legs: [
        new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse('2026-10-20'), departureDate: CarbonImmutable::parse('2026-10-23'), lines: [$line('kinabatangan')]),
        new PackageLegInputData(propertyId: $setup['sepilok']->id, arrivalDate: CarbonImmutable::parse('2026-10-23'), departureDate: CarbonImmutable::parse('2026-10-24'), lines: [$line('sepilok')]),
    ]))->seller;

    expect((string) BigDecimal::sum(...UnitNight::query()->where('reservation_unit_id', $seller->units()->sole()->id)->pluck('amount')->all()))->toBe('1400.00')
        ->and($seller->units()->sole()->nights()->count())->toBe(3);
});

test('a staff member without reservations.manage at the partner lodge is refused', function () {
    $setup = packageBookingSetup();

    $result = bookPackage($setup, actor: $setup['kinabatanganOwner']);

    expect($result->refusal)->toBe('partner_access_denied')
        ->and($result->legIndex)->toBe(1)
        ->and(Reservation::query()->exists())->toBeFalse();
});

test('stays that overlap, a missing or second selling stay, and a lodge outside the package or with an archived partner plan are refused', function (string $case, string $refusal) {
    $setup = packageBookingSetup();
    $line = fn (string $lodge): PackageLineInputData => new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2);
    $kinabatangan = fn (string $from, string $to): PackageLegInputData => new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse($from), departureDate: CarbonImmutable::parse($to), lines: [$line('kinabatangan')]);
    $sepilok = fn (string $from, string $to): PackageLegInputData => new PackageLegInputData(propertyId: $setup['sepilok']->id, arrivalDate: CarbonImmutable::parse($from), departureDate: CarbonImmutable::parse($to), lines: [$line('sepilok')]);

    if ($case === 'outside') {
        RatePlanPackageLeg::query()->whereNotNull('partner_rate_plan_id')->delete();
    }

    if ($case === 'archived partner plan') {
        $setup['partnerPlan']->forceFill(['archived_at' => now()])->save();
    }

    $legs = match ($case) {
        'overlap' => [$sepilok('2026-10-21', '2026-10-23'), $kinabatangan('2026-10-22', '2026-10-24')],
        'no seller' => [$sepilok('2026-10-21', '2026-10-23')],
        'two sellers' => [$kinabatangan('2026-10-21', '2026-10-22'), $kinabatangan('2026-10-23', '2026-10-24')],
        'outside', 'archived partner plan' => [$sepilok('2026-10-21', '2026-10-23'), $kinabatangan('2026-10-23', '2026-10-25')],
    };

    expect(bookPackage($setup, packageBookingData($setup, legs: $legs))->refusal)->toBe($refusal)
        ->and(Reservation::query()->exists())->toBeFalse();
})->with([
    ['overlap', 'legs_overlap'],
    ['no seller', 'seller_leg_required'],
    ['two sellers', 'seller_leg_required'],
    ['outside', 'partner_not_in_package'],
    ['archived partner plan', 'partner_not_in_package'],
]);

test('a partner stay the partner cannot book rolls back the whole package', function () {
    $setup = packageBookingSetup();
    $line = fn (string $lodge): PackageLineInputData => new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2);

    $result = bookPackage($setup, packageBookingData($setup, legs: [
        new PackageLegInputData(propertyId: $setup['sepilok']->id, arrivalDate: CarbonImmutable::parse('2026-10-21'), departureDate: CarbonImmutable::parse('2026-10-23'), lines: [$line('sepilok'), $line('sepilok'), $line('sepilok'), $line('sepilok')]),
        new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse('2026-10-23'), departureDate: CarbonImmutable::parse('2026-10-25'), lines: [$line('kinabatangan')]),
    ]));

    expect($result->isRefused())->toBeTrue()
        ->and($result->legIndex)->toBe(0)
        ->and(Reservation::query()->exists())->toBeFalse()
        ->and(PackageStay::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'package.booked')->exists())->toBeFalse();
});

test('a package booking is refused when the package stops being one while it is booked', function () {
    $setup = packageBookingSetup();
    $data = packageBookingData($setup);
    Reservation::creating(fn () => RatePlan::query()->whereKey($data->ratePlanId)->update(['pricing_basis' => PricingBasis::PerRoom, 'package_unit' => null, 'fixed_nights' => null, 'drop_out_pricing' => null]));

    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], $data);

    expect($result->refusal)->toBe(PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND)
        ->and(Reservation::query()->count())->toBe(0);
});
