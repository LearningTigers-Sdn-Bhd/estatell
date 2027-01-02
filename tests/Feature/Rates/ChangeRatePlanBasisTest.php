<?php

use App\Actions\Rates\ChangeRatePlanBasis;
use App\Actions\Rates\SaveRates;
use App\Data\Rates\RateRestrictionsData;
use App\Enums\AgeBandPricing;
use App\Enums\GatewayPaymentStatus;
use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Enums\RateDerivation;
use App\Enums\StayDiscountType;
use App\Enums\Weekday;
use App\Events\RatesChanged;
use App\Models\BookingClient;
use App\Models\BookingHold;
use App\Models\BookingHoldLine;
use App\Models\ChannelRatePlanMapping;
use App\Models\ConciergeQuote;
use App\Models\DynamicRateSetting;
use App\Models\FacilityBooking;
use App\Models\GatewayPayment;
use App\Models\PackagePrice;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\PropertySetting;
use App\Models\Rate;
use App\Models\RateOccupancyPrice;
use App\Models\RatePlan;
use App\Models\RatePlanActivity;
use App\Models\RatePlanInclusion;
use App\Models\RatePlanPackageLeg;
use App\Models\RatePlanPart;
use App\Models\RatePlanStayDiscount;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\TimelineSetting;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\PricingBasisLock;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TourSetup.php';

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->property = $this->owner->property;
    PropertyAgeGroup::factory()->for($this->property)->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    PropertyAgeGroup::factory()->for($this->property)->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    $this->roomType = RoomType::factory()->for($this->property)->create(['name' => 'Garden Chalet']);
    $this->plan = RatePlan::factory()->for($this->property)->create(['name' => 'Escape', 'description' => 'Two nights']);
    $this->plan->roomTypes()->attach($this->roomType);
    $this->change = fn (RatePlan $plan, PricingBasis $basis, ?PackageUnit $unit = null, ?int $nights = null): bool => app(ChangeRatePlanBasis::class)($this->owner, $plan, $basis, $unit, $nights);
    $this->expiredHold = function (DateTimeInterface $expiredAt): BookingHold {
        $hold = BookingHold::factory()->for($this->property)->expired()->create(['expires_at' => $expiredAt]);
        BookingHoldLine::factory()->for($hold, 'hold')->create(['rate_plan_id' => $this->plan->id]);

        return $hold;
    };
    $this->lockMessage = fn (RatePlan $plan): ?string => app(PricingBasisLock::class)->message($plan->refresh());
});

test('a live nightly plan becomes per guest: prices go, discounts and restrictions stay', function () {
    Event::fake([RatesChanged::class]);
    $priced = Rate::factory()->create(['rate_plan_id' => $this->plan->id, 'room_type_id' => $this->roomType->id, 'date' => '2026-10-20', 'amount' => '200.00']);
    $closed = Rate::factory()->create(['rate_plan_id' => $this->plan->id, 'room_type_id' => $this->roomType->id, 'date' => '2026-10-21', 'amount' => '200.00', 'stop_sell' => true]);
    RateOccupancyPrice::factory()->create(['rate_id' => $closed->id]);
    RatePlanStayDiscount::factory()->for($this->plan)->create();

    expect(($this->change)($this->plan, PricingBasis::PerGuest))->toBeTrue();

    $plan = $this->plan->refresh();

    expect($plan->pricing_basis)->toBe(PricingBasis::PerGuest)
        ->and(Rate::query()->find($priced->id))->toBeNull()
        ->and($closed->refresh()->amount)->toBeNull()
        ->and($closed->stop_sell)->toBeTrue()
        ->and(RateOccupancyPrice::query()->count())->toBe(0)
        ->and($plan->stayDiscounts()->count())->toBe(1)
        ->and($plan->childPrices()->orderBy('id')->get()->map(fn ($price): array => [$price->pricing, $price->value])->all())
        ->toBe([[AgeBandPricing::Free, null], [AgeBandPricing::Percent, '50.00']]);

    Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->ratePlanId === $plan->id);
    expect(Activity::query()->where('event', 'rate_plan.basis_changed')->sole()->properties->only(['from', 'to'])->all())->toBe(['from' => 'per_room', 'to' => 'per_guest']);
});

test('a nightly plan becomes a package: discounts and the Timeline default go, the rest stays', function () {
    $this->plan->update(['extra_adult_amount' => '50.00']);
    RatePlanStayDiscount::factory()->for($this->plan)->create();
    RatePlanInclusion::factory()->for($this->plan)->create();
    $timeline = TimelineSetting::factory()->for($this->property)->create(['default_rate_plan_id' => $this->plan->id]);

    expect(($this->change)($this->plan, PricingBasis::Package, PackageUnit::PerGuest, 3))->toBeTrue();

    $plan = $this->plan->refresh();

    expect($plan->only(['pricing_basis', 'package_unit', 'fixed_nights', 'name', 'description', 'extra_adult_amount']))
        ->toBe(['pricing_basis' => PricingBasis::Package, 'package_unit' => PackageUnit::PerGuest, 'fixed_nights' => 3, 'name' => 'Escape', 'description' => 'Two nights', 'extra_adult_amount' => '0.00'])
        ->and($plan->stayDiscounts()->count())->toBe(0)
        ->and($plan->childPrices()->count())->toBe(2)
        ->and($plan->inclusions()->count())->toBe(1)
        ->and($plan->roomTypes()->pluck('room_types.id')->all())->toBe([$this->roomType->id])
        ->and($timeline->refresh()->default_rate_plan_id)->toBeNull();
});

test('an amount discount keeps its value from Per room to Per guest, and is once per room on the way back', function () {
    $discount = RatePlanStayDiscount::factory()->for($this->plan)->create(['min_nights' => 2, 'from_night' => 1, 'discount_type' => StayDiscountType::Amount, 'value' => '20.00']);
    $discounted = function (): string {
        foreach (['2027-03-01', '2027-03-02'] as $date) {
            Rate::factory()->create(['rate_plan_id' => $this->plan->id, 'room_type_id' => $this->roomType->id, 'date' => $date, 'amount' => '200.00']);
        }

        $quote = app(RateQuoteService::class)->quote(new RateQuoteRequest($this->plan->fresh(), $this->roomType, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-03'), 2, [], 1));

        return (string) Money::sum(...array_map(fn (NightPrice $night): Money => $night->discountAmount, $quote->nights))->getAmount();
    };

    PropertySetting::factory()->for($this->property)->create();
    expect($discounted())->toBe('40.00')
        ->and(($this->change)($this->plan, PricingBasis::PerGuest))->toBeTrue()
        ->and($discounted())->toBe('40.00');

    $discount->update(['per_room' => false]);

    expect(($this->change)($this->plan, PricingBasis::PerRoom))->toBeTrue()
        ->and($discounted())->toBe('40.00')
        ->and($discount->refresh()->per_room)->toBeFalse();
});

test('the Timeline default stays when the plan is still nightly', function () {
    $timeline = TimelineSetting::factory()->for($this->property)->create(['default_rate_plan_id' => $this->plan->id]);

    expect(($this->change)($this->plan, PricingBasis::PerGuest))->toBeTrue()
        ->and($timeline->refresh()->default_rate_plan_id)->toBe($this->plan->id);
});

test('a package becomes nightly without its package setup', function () {
    $extraNights = RatePlan::factory()->for($this->property)->create();
    $package = RatePlan::factory()->for($this->property)->package()->create(['extra_night_rate_plan_id' => $extraNights->id, 'drop_out_pricing' => 'reprice', 'single_supplement' => '90.00']);
    PackagePrice::factory()->for($package)->create(['room_type_id' => $this->roomType->id]);
    RatePlanActivity::factory()->for($package)->create();
    RatePlanPackageLeg::factory()->for($package)->create();
    $package->arrivalWeekdays()->create(['weekday' => Weekday::cases()[0]]);

    expect(($this->change)($package, PricingBasis::PerRoom))->toBeTrue();

    $package->refresh();

    expect($package->only(['pricing_basis', 'package_unit', 'fixed_nights', 'extra_night_rate_plan_id', 'drop_out_pricing', 'single_supplement']))
        ->toBe(['pricing_basis' => PricingBasis::PerRoom, 'package_unit' => null, 'fixed_nights' => null, 'extra_night_rate_plan_id' => null, 'drop_out_pricing' => null, 'single_supplement' => '0.00'])
        ->and($package->packagePrices()->count())->toBe(0)
        ->and($package->activities()->count())->toBe(0)
        ->and($package->packageLegs()->count())->toBe(0)
        ->and($package->arrivalWeekdays()->count())->toBe(0)
        ->and($package->childPrices()->count())->toBe(0);
});

test('changing what a package is charged on clears its prices only', function () {
    $package = RatePlan::factory()->for($this->property)->package(PackageUnit::PerRoom, 2)->create(['extra_adult_amount' => '50.00', 'extra_child_amount' => '20.00', 'drop_out_pricing' => 'reprice']);
    $package->arrivalWeekdays()->create(['weekday' => Weekday::cases()[0]]);
    PackagePrice::factory()->for($package)->create(['room_type_id' => $this->roomType->id]);
    RatePlanActivity::factory()->for($package)->create();
    RatePlanPackageLeg::factory()->for($package)->create();

    expect(($this->change)($package, PricingBasis::Package, PackageUnit::PerGuest, 5))->toBeTrue();

    $package->refresh();

    expect($package->package_unit)->toBe(PackageUnit::PerGuest)
        ->and($package->fixed_nights)->toBe(2)
        ->and($package->only(['extra_adult_amount', 'extra_child_amount']))->toBe(['extra_adult_amount' => '0.00', 'extra_child_amount' => '0.00'])
        ->and($package->drop_out_pricing)->not->toBeNull()
        ->and($package->arrivalWeekdays()->count())->toBe(1)
        ->and($package->packagePrices()->count())->toBe(0)
        ->and($package->childPrices()->count())->toBe(2)
        ->and($package->activities()->count())->toBe(1)
        ->and($package->packageLegs()->count())->toBe(1);
});

test('price parts go with the package, and keep only their names and items when its unit changes', function () {
    $package = RatePlan::factory()->for($this->property)->package(PackageUnit::PerRoom, 2)->create(['single_supplement' => '90.00', 'split_policy_fees' => true]);
    RatePlanPart::factory()->for($package)->create(['name' => 'River tour', 'single_supplement_amount' => '30.00']);

    expect(($this->change)($package, PricingBasis::Package, PackageUnit::PerGuest))->toBeTrue()
        ->and($package->parts()->sole()->only(['name', 'single_supplement_amount']))->toBe(['name' => 'River tour', 'single_supplement_amount' => '0.00'])
        ->and($package->refresh()->split_policy_fees)->toBeTrue()
        ->and(($this->change)($package, PricingBasis::PerRoom))->toBeTrue()
        ->and($package->parts()->count())->toBe(0)
        ->and($package->refresh()->split_policy_fees)->toBeFalse();
});

test('choosing the current pricing type changes nothing', function () {
    Rate::factory()->create(['rate_plan_id' => $this->plan->id, 'room_type_id' => $this->roomType->id]);

    expect(($this->change)($this->plan, PricingBasis::PerRoom))->toBeTrue()
        ->and($this->plan->rates()->count())->toBe(1)
        ->and(Activity::query()->where('event', 'rate_plan.basis_changed')->count())->toBe(0);
});

test('a new package needs a unit and 1 to 30 nights, and Day use and Per bed are refused', function (PricingBasis $basis, ?PackageUnit $unit, ?int $nights) {
    expect(($this->change)($this->plan, $basis, $unit, $nights))->toBeFalse()
        ->and($this->plan->refresh()->pricing_basis)->toBe(PricingBasis::PerRoom);
})->with([
    'no unit' => [PricingBasis::Package, null, 2],
    'no nights' => [PricingBasis::Package, PackageUnit::PerRoom, null],
    'day tour' => [PricingBasis::Package, PackageUnit::PerRoom, 0],
    'too long' => [PricingBasis::Package, PackageUnit::PerRoom, 31],
    'day use' => [PricingBasis::DayUse, null, null],
    'per bed' => [PricingBasis::PerBed, null, null],
]);

test('a plan in use is refused with the reason and keeps its prices', function (Closure $use, string $reason) {
    Rate::factory()->create(['rate_plan_id' => $this->plan->id, 'room_type_id' => $this->roomType->id]);
    $use->call($this);

    expect(($this->lockMessage)($this->plan))->toContain($reason)
        ->and(($this->change)($this->plan, PricingBasis::PerGuest))->toBeFalse()
        ->and($this->plan->refresh()->pricing_basis)->toBe(PricingBasis::PerRoom)
        ->and($this->plan->rates()->count())->toBe(1)
        ->and(Activity::query()->where('event', 'rate_plan.basis_changed')->count())->toBe(0);
})->with([
    'archived' => [fn () => $this->plan->update(['archived_at' => now()]), 'is archived'],
    'cancelled booking' => [fn () => ReservationUnit::factory()->cancelled()->for(Reservation::factory()->for($this->property))->create(['rate_plan_id' => $this->plan->id]), 'has bookings'],
    'online hold' => [fn () => BookingHoldLine::factory()->for(BookingHold::factory()->for($this->property), 'hold')->create(['rate_plan_id' => $this->plan->id]), 'booking this plan online'],
    'late payment' => [fn () => GatewayPayment::factory()->create(['booking_hold_id' => ($this->expiredHold)(now()->subHours(23))->id]), 'started to pay'],
    'failed payment the guest can retry' => [fn () => GatewayPayment::factory()->create(['booking_hold_id' => ($this->expiredHold)(now()->subHour())->id, 'status' => GatewayPaymentStatus::Failed]), 'started to pay'],
    'open quote' => [fn () => ConciergeQuote::factory()->for($this->property)->create(['rate_plan_id' => $this->plan->id]), 'open quote'],
    'follows a plan' => [fn () => $this->plan->update(['parent_rate_plan_id' => RatePlan::factory()->for($this->property)->create(['name' => 'Parent'])->id, 'derivation' => RateDerivation::Percent, 'derivation_value' => '10.00']), 'follows Parent'],
    'archived follower' => [fn () => RatePlan::factory()->for($this->property)->archived()->create(['name' => 'Breakfast', 'parent_rate_plan_id' => $this->plan->id, 'derivation' => RateDerivation::Percent, 'derivation_value' => '10.00']), 'Breakfast (archived)'],
    'extra nights' => [fn () => RatePlan::factory()->for($this->property)->package()->create(['name' => 'Dive', 'extra_night_rate_plan_id' => $this->plan->id]), 'extra nights: Dive'],
    'extra nights of a bed' => [fn () => RatePlan::factory()->for($this->property)->package()->create(['name' => 'Dorm dive', 'extra_bed_night_rate_plan_id' => $this->plan->id]), 'extra nights: Dorm dive'],
    'a night of another plan\'s stay' => [fn () => UnitNight::factory()->create(['reservation_unit_id' => ReservationUnit::factory()->for(Reservation::factory()->for($this->property))->create()->id, 'rate_plan_id' => $this->plan->id]), 'has bookings'],
    'group rate' => [fn () => RatePlan::factory()->for($this->property)->create(['name' => 'FIT', 'max_rooms' => 5, 'group_rate_plan_id' => $this->plan->id]), 'group rate: FIT'],
    'channel manager' => [fn () => ChannelRatePlanMapping::factory()->create(['rate_plan_id' => $this->plan->id, 'room_type_id' => $this->roomType->id]), 'channel manager'],
    'dynamic rates' => [fn () => DynamicRateSetting::factory()->for($this->property)->create()->ratePlans()->attach($this->plan), 'Dynamic rates'],
]);

test('a partner lodge plan names the package and its lodge', function () {
    $lodge = Property::factory()->create(['name' => 'River Lodge']);
    $package = RatePlan::factory()->for($lodge)->package()->create(['name' => 'Gems']);
    RatePlanPackageLeg::factory()->for($package)->create(['leg_property_id' => $this->property->id, 'partner_rate_plan_id' => $this->plan->id]);

    expect(($this->lockMessage)($this->plan))->toContain('Gems at River Lodge')
        ->and(($this->change)($this->plan, PricingBasis::PerGuest))->toBeFalse();
});

test('ended holds and quotes do not lock the plan', function () {
    $client = BookingClient::factory()->create();
    $holds = BookingHold::factory()->for($this->property)->expired()->count(2)->sequence([], ['expires_at' => now()->subHours(25)])->create(['booking_client_id' => $client->id]);
    $holds->each(fn (BookingHold $hold) => BookingHoldLine::factory()->for($hold, 'hold')->create(['rate_plan_id' => $this->plan->id]));
    GatewayPayment::factory()->create(['booking_hold_id' => $holds->last()->id]);
    ConciergeQuote::factory()->for($this->property)->expired()->create(['rate_plan_id' => $this->plan->id]);

    expect(($this->lockMessage)($this->plan))->toBeNull()
        ->and(($this->change)($this->plan, PricingBasis::PerGuest))->toBeTrue();
});

test('a day tour and a plan once booked as a tour are locked', function () {
    $setup = tourSetup();

    expect(($this->lockMessage)($setup['plan']))->toContain('day tour');

    $setup['plan']->update(['fixed_nights' => 1, 'tour_facility_id' => null]);
    FacilityBooking::factory()->create(['event_id' => $setup['event']->id, 'facility_id' => $setup['boat']->id, 'tour_rate_plan_id' => $setup['plan']->id]);

    expect(($this->lockMessage)($setup['plan']))->toContain('has bookings');
});

test('a package that sells beds cannot become a room plan, and archived beds are unlinked', function () {
    $package = RatePlan::factory()->for($this->property)->package()->create();
    $dorm = RoomType::factory()->for($this->property)->bed()->create(['name' => 'Dorm']);
    $package->roomTypes()->attach([$this->roomType->id, $dorm->id]);

    expect(app(PricingBasisLock::class)->roomTypeMessage($package, PricingBasis::PerRoom))->toContain('Dorm')
        ->and(($this->change)($package, PricingBasis::PerRoom))->toBeFalse();

    $dorm->update(['archived_at' => now()]);

    expect(($this->change)($package, PricingBasis::PerRoom))->toBeTrue()
        ->and($package->roomTypes()->pluck('room_types.id')->all())->toBe([$this->roomType->id]);
});

test('the Details tab offers the change and saves it', function () {
    PropertySetting::factory()->for($this->property)->create();
    $edit = route('settings.rate-plans.edit', [$this->property, $this->plan]);

    $this->actingAs($this->owner)->get($edit)->assertInertia(fn (Assert $page) => $page
        ->where('pricingType.label', 'Per room')
        ->where('pricingType.lockedReason', null)
        ->where('pricingType.options.2', ['value' => 'package', 'label' => 'Package', 'refusal' => null]));

    $this->put(route('settings.rate-plans.pricing-type.update', [$this->property, $this->plan]), ['pricing_basis' => 'package', 'package_unit' => 'per_room', 'fixed_nights' => 3])
        ->assertRedirect($edit)
        ->assertInertiaFlash('toast.type', 'success');

    expect($this->plan->refresh()->only(['package_unit', 'fixed_nights']))->toBe(['package_unit' => PackageUnit::PerRoom, 'fixed_nights' => 3]);

    $this->get($edit)->assertInertia(fn (Assert $page) => $page->where('pricingType.label', 'Package, charged per room'));

    $this->put(route('settings.rate-plans.pricing-type.update', [$this->property, $this->plan]), ['pricing_basis' => 'package', 'package_unit' => 'per_guest'])
        ->assertSessionHasNoErrors();

    expect($this->plan->refresh()->only(['package_unit', 'fixed_nights']))->toBe(['package_unit' => PackageUnit::PerGuest, 'fixed_nights' => 3]);
});

test('the request refuses wrong input, a locked plan and a room type that does not fit', function () {
    PropertySetting::factory()->for($this->property)->create();
    $put = fn (RatePlan $plan, array $data) => $this->actingAs($this->owner)->put(route('settings.rate-plans.pricing-type.update', [$this->property, $plan]), $data);

    $put($this->plan, ['pricing_basis' => 'day_use'])->assertSessionHasErrors('pricing_basis');
    $put($this->plan, ['pricing_basis' => 'package', 'fixed_nights' => 0])->assertSessionHasErrors(['package_unit', 'fixed_nights']);

    $package = RatePlan::factory()->for($this->property)->package()->create();
    $package->roomTypes()->attach(RoomType::factory()->for($this->property)->bed()->create());
    $put($package, ['pricing_basis' => 'per_room'])->assertSessionHasErrors('pricing_basis');

    ReservationUnit::factory()->for(Reservation::factory()->for($this->property))->create(['rate_plan_id' => $this->plan->id]);
    $put($this->plan, ['pricing_basis' => 'per_guest'])->assertSessionHasErrors('form');

    expect($this->plan->refresh()->pricing_basis)->toBe(PricingBasis::PerRoom);
});

test('the change needs settings.manage and a plan of the property', function () {
    $other = RatePlan::factory()->create();
    $this->actingAs($this->owner)->put(route('settings.rate-plans.pricing-type.update', [$this->property, $other]), ['pricing_basis' => 'per_guest'])->assertNotFound();

    $staff = User::factory()->for($this->property)->withPermissions([])->create();
    $this->actingAs($staff)->put(route('settings.rate-plans.pricing-type.update', [$this->property, $this->plan]), ['pricing_basis' => 'per_guest'])->assertForbidden();
});

test('a price typed on a page that shows the old pricing type is refused', function (string $route, Closure $body) {
    PropertySetting::factory()->for($this->property)->create();
    $this->plan->update(['pricing_basis' => PricingBasis::PerGuest]);
    $url = str_starts_with($route, 'rates.calendar.changes') || $route === 'rates.calendar.bulk.save' ? route($route, $this->property) : route($route, [$this->property, $this->plan]);
    $send = fn (string $basis) => $this->actingAs($this->owner)->put($url, $body->call($this, $basis))->assertSessionHasNoErrors();

    $send('per_room')->assertInertiaFlash('toast.type', 'error');
    expect($this->plan->rates()->count())->toBe(0);

    $send('per_guest')->assertInertiaFlash('toast.type', 'success');
    expect($this->plan->rates()->sole()->amount)->toBe('200.00');
})->with([
    'pricing rules' => ['settings.rate-plans.pricing.update', fn (string $basis): array => ['pricing_basis' => $basis, 'from' => '2027-03-01', 'to' => '2027-03-01', 'room_types' => [['room_type_id' => $this->roomType->id, 'days' => [['weekday' => 1, 'amount' => '200']]]]]],
    'one plan bulk edit' => ['rates.calendar.bulk.update', fn (string $basis): array => ['pricing_basis' => $basis, 'from' => '2027-03-01', 'to' => '2027-03-01', 'room_types' => [['room_type_id' => $this->roomType->id, 'days' => [['weekday' => 1, 'amount' => '200']]]]]],
    'bulk edit' => ['rates.calendar.bulk.save', fn (string $basis): array => ['from' => '2027-03-01', 'to' => '2027-03-01', 'plans' => [['rate_plan_id' => $this->plan->id, 'pricing_basis' => $basis, 'room_types' => [['room_type_id' => $this->roomType->id, 'days' => [['weekday' => 1, 'amount' => '200']]]]]]]],
    'calendar' => ['rates.calendar.changes', fn (string $basis): array => ['changes' => [['rate_plan_id' => $this->plan->id, 'pricing_basis' => $basis, 'room_type_id' => $this->roomType->id, 'date' => '2027-03-01', 'amount' => '200', 'restrictions' => ['stop_sell' => false]]]]],
]);

test('a restriction still saves from a page that shows the old pricing type', function () {
    expect(app(SaveRates::class)($this->owner, $this->plan, '2027-03-01', '2027-03-01', [['room_type_id' => $this->roomType->id, 'days' => []]], new RateRestrictionsData(stopSell: true), PricingBasis::PerGuest))->toBe(1);
});

test('package prices and discounts from a page that shows the old pricing type are refused', function () {
    PropertySetting::factory()->for($this->property)->create();
    $package = RatePlan::factory()->for($this->property)->package(PackageUnit::PerRoom, 2)->create();
    $package->roomTypes()->attach($this->roomType);
    $prices = ['weekdays' => [Weekday::cases()[0]->value], 'prices' => [['room_type_id' => $this->roomType->id, 'arrival_from' => '2027-03-01', 'arrival_to' => '2027-03-31', 'amount' => '700']]];
    $discounts = ['discounts' => [['min_nights' => 3, 'discount_type' => 'amount', 'value' => '20', 'from_night' => 1]]];
    $this->actingAs($this->owner);

    $this->put(route('settings.rate-plans.pricing.package.update', [$this->property, $package]), [...$prices, 'package_unit' => 'per_guest'])->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'error');
    $this->put(route('settings.rate-plans.discounts.update', [$this->property, $this->plan]), [...$discounts, 'pricing_basis' => 'per_guest'])->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'error');

    expect($package->packagePrices()->count())->toBe(0)->and($this->plan->stayDiscounts()->count())->toBe(0);

    $this->put(route('settings.rate-plans.pricing.package.update', [$this->property, $package]), [...$prices, 'package_unit' => 'per_room'])->assertInertiaFlash('toast.type', 'success');
    $this->put(route('settings.rate-plans.discounts.update', [$this->property, $this->plan]), [...$discounts, 'pricing_basis' => 'per_room'])->assertInertiaFlash('toast.type', 'success');

    expect($package->packagePrices()->count())->toBe(1)->and($this->plan->stayDiscounts()->count())->toBe(1);
});
