<?php

use App\Actions\Platform\SetPropertyFeature;
use App\Actions\Property\UpdatePropertyProfile;
use App\Actions\Rates\DeleteMarketCalendar;
use App\Actions\Rates\DeleteMarketDate;
use App\Actions\Rates\SaveMarketDate;
use App\Actions\Reservations\CreateReservation;
use App\Data\Reservations\NewReservationData;
use App\Enums\AriChangeKind;
use App\Enums\PermissionEnum;
use App\Enums\PlatformFeature;
use App\Enums\RateDerivation;
use App\Enums\UnitStatus;
use App\Events\RatesChanged;
use App\Events\ReservationChanged;
use App\Features\DynamicRates as DynamicRatesFeature;
use App\Features\MarketCalendar as MarketCalendarFeature;
use App\Models\ChannelAriChange;
use App\Models\DynamicRateHoliday;
use App\Models\DynamicRateSetting;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\User;
use App\Services\BookingEngine\BookingCalendar;
use App\Services\BookingEngine\BookingOffer;
use App\Services\BookingEngine\BookingOffers;
use App\Services\Channels\ChannelAriValues;
use App\Services\Rates\RateCalendarService;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\StayView\StayViewQuery;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/BookingSetup.php';
require_once __DIR__.'/../Support/BookingApiSetup.php';
require_once __DIR__.'/../Support/ChannelStructure.php';

/**
 * Turns dynamic rates on: 10% off from 0%, the saved rate from 20%, 15% more from 40%, 30% more from 80%.
 *
 * @param  list<RatePlan>  $plans
 * @param  list<RoomType>  $roomTypes
 */
function dynamicRates(Property $property, array $plans, array $roomTypes, bool $enabled = true): DynamicRateSetting
{
    $settings = DynamicRateSetting::factory()->for($property)->create(['enabled' => $enabled]);
    $settings->tiers()->createMany([
        ['occupancy_from' => 80, 'percent' => '30'],
        ['occupancy_from' => 0, 'percent' => '-10'],
        ['occupancy_from' => 20, 'percent' => '0'],
        ['occupancy_from' => 40, 'percent' => '15'],
    ]);
    $settings->ratePlans()->attach(array_map(fn (RatePlan $plan): int => $plan->id, $plans));
    $settings->roomTypes()->attach(array_map(fn (RoomType $type): int => $type->id, $roomTypes));
    $property->unsetRelation('dynamicRateSetting');
    Feature::for($property)->activate(DynamicRatesFeature::class);

    return $settings;
}

/**
 * Books rooms (RM 100 a night) and beds of `bookingSetup()`, which has 2 rooms and 3 beds: a room is 50% of its
 * room type, a bed 33%.
 *
 * @param  array<string, mixed>  $setup
 */
function bookDynamic(array $setup, int $rooms = 0, int $beds = 0, string $arrival = '2026-10-20', string $departure = '2026-10-21'): Reservation
{
    $line = fn (RoomType $type, RatePlan $plan, int $adults, int $count): array => ['roomTypeId' => $type->id, 'ratePlanId' => $plan->id, 'arrivalDate' => $arrival, 'departureDate' => $departure, 'adults' => $adults, 'beds' => $count];
    $lines = $rooms === 0 ? [] : array_fill(0, $rooms, $line($setup['roomType'], $setup['plan'], 2, 1));

    if ($beds > 0) {
        $lines[] = $line($setup['dorm'], $setup['bedPlan'], 1, $beds);
    }

    $result = app(CreateReservation::class)($setup['user'], $setup['property']->fresh(), NewReservationData::from([
        'bookerGuestId' => $setup['guest']->id,
        'bookingSource' => BookingSourceFactory::directFor($setup['property']->id),
        'units' => $lines,
    ]));

    expect($result->refusal)->toBeNull();

    return $result->reservation;
}

/** Changes the price on every date of a calendar, or on one date, and turns Holidays and events on. */
function holidayRate(DynamicRateSetting $settings, MarketCalendar|MarketDate $target, string $percent): DynamicRateHoliday
{
    Feature::for($settings->property)->activate(MarketCalendarFeature::class);

    return $settings->holidays()->create([
        $target instanceof MarketDate ? 'market_date_id' : 'market_calendar_id' => $target->id,
        'percent' => $percent,
    ]);
}

function dynamicTotal(RatePlan $plan, RoomType $roomType, string $arrival = '2026-10-20', string $departure = '2026-10-21'): string
{
    return (string) app(RateQuoteService::class)->quote(new RateQuoteRequest(RatePlan::query()->findOrFail($plan->id), $roomType, CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure), 2))->total->getAmount();
}

/** @return list<string> */
function bookedAmounts(Reservation $reservation): array
{
    return $reservation->units()->with('nights')->get()->flatMap(fn ($unit) => $unit->nights->pluck('amount'))->sort()->values()->all();
}

test('each night takes the highest tier the occupancy of its own room type reaches', function () {
    $setup = bookingSetup();
    dynamicRates($setup['property'], [$setup['plan'], $setup['bedPlan']], [$setup['roomType'], $setup['dorm']]);

    bookDynamic($setup, beds: 1);
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('90.00')
        ->and(bookedAmounts(bookDynamic($setup, beds: 1)))->toBe(['40.00']);

    bookDynamic($setup, rooms: 1);
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('115.00')
        ->and(dynamicTotal($setup['plan'], $setup['roomType'], departure: '2026-10-22'))->toBe('205.00');

    bookDynamic($setup, rooms: 1);
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('130.00')
        ->and(bookedAmounts(bookDynamic($setup, beds: 1)))->toBe(['46.00']);
});

test('prices do not change while it is off, or for a plan or room type that is not picked', function (Closure $scope) {
    $setup = bookingSetup();
    $scope($setup);

    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('100.00');
})->with([
    'off' => [fn (array $setup) => dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']], enabled: false)],
    'another plan' => [fn (array $setup) => dynamicRates($setup['property'], [$setup['bedPlan']], [$setup['roomType']])],
    'another room type' => [fn (array $setup) => dynamicRates($setup['property'], [$setup['plan']], [$setup['dorm']])],
]);

test('a plan that follows another takes the changed price once', function () {
    $setup = bookingSetup();
    $breakfast = RatePlan::factory()->for($setup['property'])->create(['parent_rate_plan_id' => $setup['plan']->id, 'derivation' => RateDerivation::Amount, 'derivation_value' => '50.00']);
    $breakfast->roomTypes()->attach($setup['roomType']);
    dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);

    expect(dynamicTotal($breakfast, $setup['roomType']))->toBe('140.00');
});

test('a booking of many rooms does not raise its own price, and keeps it later', function () {
    $setup = bookingSetup();
    dynamicRates($setup['property'], [$setup['plan'], $setup['bedPlan']], [$setup['roomType'], $setup['dorm']]);

    $reservation = bookDynamic($setup, rooms: 2, beds: 2);
    expect(bookedAmounts($reservation))->toBe(['36.00', '36.00', '90.00', '90.00']);

    bookDynamic($setup, beds: 1);
    expect(bookedAmounts($reservation))->toBe(['36.00', '36.00', '90.00', '90.00']);
});

test('a cancelled room no longer counts', function () {
    $setup = bookingSetup();
    dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    $reservation = bookDynamic($setup, rooms: 1);
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('115.00');
    $reservation->units()->update(['status' => UnitStatus::Cancelled]);

    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('90.00');
});

test('the calendar and the Timeline keep the saved price beside the price of now', function () {
    $setup = bookingSetup();
    dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    bookDynamic($setup, rooms: 1);
    $property = $setup['property']->fresh();
    [$from, $to] = [CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-20')];

    $service = app(RateCalendarService::class);
    $plans = collect($service->forRange($property, $from, $to, $from, 'MYR')->roomTypes)->flatMap(fn ($type) => $type->plans)->keyBy('id');
    $saved = $service->forPlan($property, $setup['plan'], $from, $to, 'MYR')->roomTypes[0]->plans[0]->cells[0];
    $day = collect(app(StayViewQuery::class)->rates($property, $from, $to))->firstWhere('ratePlanId', $setup['plan']->id)->days[0];

    expect($plans[$setup['plan']->id]->cells[0])->amount->toBe('100.00')->dynamicAmount->toBe('115.00')
        ->and($plans[$setup['bedPlan']->id]->cells[0])->amount->toBe('40.00')->dynamicAmount->toBeNull()
        ->and($saved)->amount->toBe('100.00')->dynamicAmount->toBeNull()
        ->and($day)->amount->toBe('100.00')->dynamicAmount->toBe('115.00');
});

test('the website offers and its calendar have the price of now', function () {
    $setup = bookingApiProperty();
    dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    bookDynamic($setup, rooms: 1);
    $property = $setup['property']->fresh();
    [$arrival, $departure] = [CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22')];

    $offer = collect(app(BookingOffers::class)->forStay($property, $arrival, $departure, 2, [], null))
        ->sole(fn (BookingOffer $offer): bool => $offer->ratePlan->is($setup['plan']) && $offer->roomType->is($setup['roomType']));
    RatePlan::query()->whereKeyNot($setup['plan']->id)->update(['bookable_online' => false]);

    expect((string) $offer->roomTotal->getAmount())->toBe('205.00')
        ->and(app(BookingCalendar::class)->forRange($property, $arrival, $arrival)[0]->lowestPrice)->toBe('115.00');
});

test('channels get the price of now', function () {
    $setup = channelAriSetup();
    channelRate($setup['ratePlan'], $setup['roomType'], '2026-10-14', '100.00');
    dynamicRates($setup['property'], [$setup['ratePlan']], [$setup['roomType']]);
    $day = CarbonImmutable::parse('2026-10-14');

    expect(app(ChannelAriValues::class)->restrictions($setup['ratePlan']->fresh(), $setup['roomType'], $day, $day, 'MYR')['2026-10-14']['rate'])->toBe('90.00');
});

test('a booking sends the channels new prices of its own room type, only while it is on', function (bool $enabled, bool $ownRoomType, array $kinds) {
    Queue::fake();
    $setup = channelAriSetup();
    $other = channelRoomType($setup['property'], 'Garden');
    dynamicRates($setup['property'], [$setup['ratePlan']], [$setup['roomType']], $enabled);

    ReservationChanged::dispatch($setup['property']->id, '2026-10-20', '2026-10-21', $ownRoomType ? $setup['roomType']->id : $other->id);

    expect(ChannelAriChange::query()->orderBy('id')->get()->map(fn (ChannelAriChange $change): AriChangeKind => $change->kind)->all())->toBe($kinds);
})->with([
    'on' => [true, true, [AriChangeKind::Availability, AriChangeKind::Rates]],
    'on, another room type' => [true, false, []],
    'off' => [false, true, [AriChangeKind::Availability]],
]);

test('staff save the switch, the tiers and what they count for', function () {
    Event::fake([RatesChanged::class]);
    $setup = bookingSetup();
    Feature::for($setup['property'])->activate(DynamicRatesFeature::class);
    $property = $setup['property'];
    $payload = ['enabled' => true, 'tiers' => [['occupancy_from' => 70, 'percent' => '15'], ['occupancy_from' => 0, 'percent' => '-12.5']], 'rate_plan_ids' => [$setup['plan']->id], 'room_type_ids' => [$setup['roomType']->id]];

    $this->actingAs($setup['user'])->get(route('rates.dynamic.edit', $property))->assertInertia(fn (Assert $page) => $page
        ->component('rates/dynamic')
        ->where('dynamicRates.enabled', false)
        ->has('dynamicRates.ratePlanIds', 2)
        ->has('roomTypes', 2));

    $this->put(route('rates.dynamic.update', $property), $payload)->assertSessionHasNoErrors();
    $this->put(route('rates.dynamic.update', $property), [...$payload, 'tiers' => [['occupancy_from' => 70, 'percent' => '20'], ['occupancy_from' => 0, 'percent' => '-12.5']]])->assertSessionHasNoErrors();

    $this->get(route('rates.dynamic.edit', $property))->assertInertia(fn (Assert $page) => $page
        ->where('dynamicRates.enabled', true)
        ->where('dynamicRates.tiers', [['occupancyFrom' => 0, 'percent' => '-12.50'], ['occupancyFrom' => 70, 'percent' => '20.00']])
        ->where('dynamicRates.ratePlanIds', [$setup['plan']->id])
        ->where('dynamicRates.roomTypeIds', [$setup['roomType']->id]));

    expect(DynamicRateSetting::query()->count())->toBe(1)
        ->and(Activity::query()->where('event', 'dynamic_rates.updated')->count())->toBe(2);
    Event::assertDispatchedTimes(RatesChanged::class, 2);
});

test('the page has the occupancy of each room type and the saved prices of the next 14 nights', function () {
    $setup = bookingSetup();
    dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    bookDynamic($setup, rooms: 1);
    $follower = RatePlan::factory()->for($setup['property'])->create(['parent_rate_plan_id' => $setup['plan']->id, 'derivation' => RateDerivation::Amount, 'derivation_value' => '50.00']);
    $follower->roomTypes()->attach($setup['roomType']);

    $this->actingAs($setup['user'])->get(route('rates.dynamic.edit', $setup['property']))->assertInertia(fn (Assert $page) => $page
        ->has('nights', 14)
        ->where('nights.0', ['date' => '2026-10-14', 'occupancy' => [$setup['roomType']->id => 0, $setup['dorm']->id => 0]])
        ->where('nights.6', ['date' => '2026-10-20', 'occupancy' => [$setup['roomType']->id => 50, $setup['dorm']->id => 0]])
        ->has('prices', 2)
        ->where('prices.0.ratePlanId', $setup['plan']->id)
        ->where('prices.0.roomTypeId', $setup['roomType']->id)
        ->has('prices.0.amounts', 7)
        ->where('prices.0.amounts.2026-10-20', '100.00'));
});

test('settings that cannot work are refused', function (Closure $changes, string $field) {
    $setup = bookingSetup();
    Feature::for($setup['property'])->activate(DynamicRatesFeature::class);
    $payload = ['enabled' => true, 'tiers' => [['occupancy_from' => 70, 'percent' => '15']], 'rate_plan_ids' => [$setup['plan']->id], 'room_type_ids' => [$setup['roomType']->id]];

    $this->actingAs($setup['user'])->put(route('rates.dynamic.update', $setup['property']), [...$payload, ...$changes($setup)])->assertSessionHasErrors($field);

    expect(DynamicRateSetting::query()->count())->toBe(0);
})->with([
    'no tiers while on' => [fn () => ['tiers' => []], 'tiers'],
    'no plans while on' => [fn () => ['rate_plan_ids' => []], 'rate_plan_ids'],
    'two tiers at one occupancy' => [fn () => ['tiers' => [['occupancy_from' => 70, 'percent' => '15'], ['occupancy_from' => 70, 'percent' => '20']]], 'tiers.1.occupancy_from'],
    'an occupancy over 100' => [fn () => ['tiers' => [['occupancy_from' => 101, 'percent' => '15']]], 'tiers.0.occupancy_from'],
    'a free room' => [fn () => ['tiers' => [['occupancy_from' => 0, 'percent' => '-100']]], 'tiers.0.percent'],
    'a plan of another property' => [fn () => ['rate_plan_ids' => [RatePlan::factory()->create()->id]], 'rate_plan_ids.0'],
    'a room type of another property' => [fn () => ['room_type_ids' => [RoomType::factory()->create()->id]], 'room_type_ids.0'],
    'a plan that follows another' => [fn (array $setup) => ['rate_plan_ids' => [RatePlan::factory()->for($setup['property'])->create(['parent_rate_plan_id' => $setup['plan']->id, 'derivation' => RateDerivation::Percent, 'derivation_value' => '-10'])->id]], 'rate_plan_ids.0'],
]);

test('only staff who manage rates reach it, in their own property', function () {
    $setup = bookingSetup();
    Feature::for($setup['property'])->activate(DynamicRatesFeature::class);
    $viewer = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::RatesView])->create();

    $this->actingAs($viewer)->get(route('rates.dynamic.edit', $setup['property']))->assertForbidden();
    $this->put(route('rates.dynamic.update', $setup['property']), [])->assertForbidden();
    $other = Property::factory()->create();
    Feature::for($other)->activate(DynamicRatesFeature::class);
    $this->actingAs($setup['user'])->get(route('rates.dynamic.edit', $other))->assertNotFound();
});

test('the feature is off until an admin turns it on, which sends the channels every price and keeps the settings', function () {
    $setup = bookingSetup();
    $property = $setup['property'];
    $page = route('rates.dynamic.edit', $property);
    $admin = User::factory()->admin()->create();

    expect(Feature::for(Property::factory()->create())->active(DynamicRatesFeature::class))->toBeFalse();

    dynamicRates($property, [$setup['plan']], [$setup['roomType']]);
    $this->actingAs($setup['user'])->get($page)->assertOk()->assertInertia(fn (Assert $page) => $page->where('dynamicRatesOn', true));
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('90.00');

    Event::fake([RatesChanged::class]);
    app(SetPropertyFeature::class)($admin, $property, PlatformFeature::DynamicRates, false);

    $this->get($page)->assertNotFound();
    $this->put(route('rates.dynamic.update', $property), [])->assertNotFound();
    $this->get(route('rates.calendar', $property))->assertInertia(fn (Assert $page) => $page->where('dynamicRatesOn', false));
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('100.00');
    Event::assertDispatchedTimes(RatesChanged::class, 1);

    app(SetPropertyFeature::class)($admin, $property, PlatformFeature::DynamicRates, true);

    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('90.00');
    Event::assertDispatchedTimes(RatesChanged::class, 2);
});

test('switching the feature sends nothing while the hotel has its own switch off', function () {
    Event::fake([RatesChanged::class]);
    $setup = bookingSetup();
    dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']], enabled: false);

    app(SetPropertyFeature::class)(User::factory()->admin()->create(), $setup['property'], PlatformFeature::DynamicRates, false);

    Event::assertNotDispatched(RatesChanged::class);
});

test('the percent of a holiday is added to the tier, on its own nights only', function () {
    $setup = bookingSetup();
    $settings = dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    $calendar = MarketCalendar::factory()->create();
    MarketDate::factory()->for($calendar, 'calendar')->create(['starts_on' => '2026-10-20', 'ends_on' => '2026-10-21']);
    holidayRate($settings, $calendar, '20');

    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('110.00');

    bookDynamic($setup, rooms: 1);
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('135.00')
        ->and(dynamicTotal($setup['plan'], $setup['roomType'], '2026-10-21', '2026-10-22'))->toBe('110.00')
        ->and(dynamicTotal($setup['plan'], $setup['roomType'], '2026-10-22', '2026-10-23'))->toBe('90.00');

    Feature::for($setup['property'])->deactivate(MarketCalendarFeature::class);
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('115.00');
});

test('a date wins over its calendar, and the highest percent counts when dates share a night', function () {
    $setup = bookingSetup();
    $settings = dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    $settings->tiers()->delete();
    $public = MarketCalendar::factory()->create();
    $date = MarketDate::factory()->for($public, 'calendar')->create(['starts_on' => '2026-10-20']);
    holidayRate($settings, $public, '40');
    holidayRate($settings, $date, '5');
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('105.00');

    $school = MarketCalendar::factory()->create();
    MarketDate::factory()->for($school, 'calendar')->create(['starts_on' => '2026-10-18', 'ends_on' => '2026-10-30']);
    holidayRate($settings, $school, '10');
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('110.00');
});

test('a tier and a holiday together stay inside the limits', function () {
    $setup = bookingSetup();
    $settings = dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    $settings->tiers()->update(['percent' => '-60']);
    holidayRate($settings, MarketDate::factory()->create(['starts_on' => '2026-10-20']), '-60');

    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('10.00');
});

test('a holiday of another state or an event of another property changes nothing', function () {
    $setup = bookingSetup();
    $setup['property']->update(['state_code' => 'Sabah']);
    $settings = dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    $settings->tiers()->delete();
    $calendar = MarketCalendar::factory()->create(['takes_property_dates' => true]);
    MarketDate::factory()->for($calendar, 'calendar')->inStates('Johor')->create(['starts_on' => '2026-10-20']);
    MarketDate::factory()->for($calendar, 'calendar')->create(['starts_on' => '2026-10-20', 'property_id' => Property::factory()]);
    holidayRate($settings, $calendar, '20');
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('100.00');

    MarketDate::factory()->for($calendar, 'calendar')->inStates('Sabah')->create(['starts_on' => '2026-10-20']);
    expect(dynamicTotal($setup['plan'], $setup['roomType']))->toBe('120.00');
});

test('the calendar and the channels have the holiday price', function () {
    $setup = channelAriSetup();
    channelRate($setup['ratePlan'], $setup['roomType'], '2026-10-14', '100.00');
    $settings = dynamicRates($setup['property'], [$setup['ratePlan']], [$setup['roomType']]);
    holidayRate($settings, MarketDate::factory()->create(['starts_on' => '2026-10-14']), '30');
    $day = CarbonImmutable::parse('2026-10-14');
    $property = $setup['property']->fresh();

    $plans = collect(app(RateCalendarService::class)->forRange($property, $day, $day, $day, 'MYR')->roomTypes)->flatMap(fn ($type) => $type->plans)->keyBy('id');

    expect(app(ChannelAriValues::class)->restrictions($setup['ratePlan']->fresh(), $setup['roomType'], $day, $day, 'MYR')['2026-10-14']['rate'])->toBe('120.00')
        ->and($plans[$setup['ratePlan']->id]->cells[0])->amount->toBe('100.00')->dynamicAmount->toBe('120.00');
});

test('staff save holidays without a tier, and they stay while Holidays and events is off', function () {
    $setup = bookingSetup();
    $property = $setup['property'];
    Feature::for($property)->activate(DynamicRatesFeature::class);
    Feature::for($property)->activate(MarketCalendarFeature::class);
    $calendar = MarketCalendar::factory()->create();
    $date = MarketDate::factory()->for($calendar, 'calendar')->create(['starts_on' => '2026-10-20']);
    MarketDate::factory()->for($calendar, 'calendar')->create(['starts_on' => '2026-10-01']);
    $payload = ['enabled' => true, 'tiers' => [], 'rate_plan_ids' => [$setup['plan']->id], 'room_type_ids' => [$setup['roomType']->id]];
    $holidays = [['calendar_id' => $calendar->id, 'date_id' => '', 'percent' => '20'], ['calendar_id' => $calendar->id, 'date_id' => (string) $date->id, 'percent' => '40']];

    $this->actingAs($setup['user'])->put(route('rates.dynamic.update', $property), [...$payload, 'holidays' => $holidays])->assertSessionHasNoErrors();
    $this->get(route('rates.dynamic.edit', $property))->assertInertia(fn (Assert $page) => $page
        ->where('dynamicRates.holidays', [
            ['calendarId' => $calendar->id, 'dateId' => null, 'percent' => '20.00'],
            ['calendarId' => $calendar->id, 'dateId' => $date->id, 'percent' => '40.00'],
        ])
        ->where('calendars', fn ($calendars) => collect($calendars)->firstWhere('id', $calendar->id)['dates'] === [['id' => $date->id, 'name' => $date->name, 'startsOn' => '2026-10-20', 'endsOn' => '2026-10-20']]));

    Feature::for($property)->deactivate(MarketCalendarFeature::class);
    $this->put(route('rates.dynamic.update', $property), $payload)->assertSessionHasErrors('tiers');
    $this->put(route('rates.dynamic.update', $property), [...$payload, 'holidays' => [], 'tiers' => [['occupancy_from' => 70, 'percent' => '15']]])->assertSessionHasNoErrors();
    $this->get(route('rates.dynamic.edit', $property))->assertInertia(fn (Assert $page) => $page->where('calendars', [])->where('dynamicRates.holidays', []));
    expect(DynamicRateHoliday::query()->count())->toBe(2);
});

test('holidays that cannot work are refused', function (Closure $rows, string $field) {
    $setup = bookingSetup();
    Feature::for($setup['property'])->activate(DynamicRatesFeature::class);
    Feature::for($setup['property'])->activate(MarketCalendarFeature::class);
    $calendar = MarketCalendar::factory()->create();

    $this->actingAs($setup['user'])->put(route('rates.dynamic.update', $setup['property']), [
        'enabled' => true, 'tiers' => [], 'rate_plan_ids' => [$setup['plan']->id], 'room_type_ids' => [$setup['roomType']->id], 'holidays' => $rows($calendar),
    ])->assertSessionHasErrors($field);

    expect(DynamicRateSetting::query()->count())->toBe(0);
})->with([
    'no holiday and no tier while on' => [fn () => [], 'tiers'],
    'a calendar of another property' => [fn () => [['calendar_id' => MarketCalendar::factory()->create(['property_id' => Property::factory()])->id, 'date_id' => null, 'percent' => '20']], 'holidays.0.calendar_id'],
    'a date that is over' => [fn (MarketCalendar $calendar) => [['calendar_id' => $calendar->id, 'date_id' => MarketDate::factory()->for($calendar, 'calendar')->create(['starts_on' => '2026-10-13'])->id, 'percent' => '20']], 'holidays.0.date_id'],
    'a free room' => [fn (MarketCalendar $calendar) => [['calendar_id' => $calendar->id, 'date_id' => null, 'percent' => '-100']], 'holidays.0.percent'],
    'a calendar twice' => [fn (MarketCalendar $calendar) => array_fill(0, 2, ['calendar_id' => $calendar->id, 'date_id' => null, 'percent' => '20']), 'holidays.1.calendar_id'],
]);

test('the channels get every price again when the holidays it uses change', function (Closure $change, int $times) {
    $setup = bookingSetup();
    $settings = dynamicRates($setup['property'], [$setup['plan']], [$setup['roomType']]);
    $date = MarketDate::factory()->create(['starts_on' => '2026-10-20']);
    holidayRate($settings, $date, '20');
    Event::fake([RatesChanged::class]);

    $change($setup, $date->fresh());

    Event::assertDispatchedTimes(RatesChanged::class, $times);
})->with([
    'the date moves' => [fn (array $setup, MarketDate $date) => app(SaveMarketDate::class)($setup['user'], null, $date, $date->calendar, ['name' => 'Moved', 'starts_on' => '2026-10-21', 'ends_on' => '2026-10-21', 'city' => null, 'may_change' => false], []), 1],
    'the date is deleted' => [fn (array $setup, MarketDate $date) => app(DeleteMarketDate::class)($setup['user'], $date), 1],
    'its calendar is deleted' => [fn (array $setup, MarketDate $date) => app(DeleteMarketCalendar::class)($setup['user'], $date->calendar), 1],
    'the property moves to another state' => [fn (array $setup) => app(UpdatePropertyProfile::class)($setup['user'], $setup['property'], ['state_code' => 'Kedah'], null, null), 1],
    'an admin turns Holidays and events off' => [fn (array $setup) => app(SetPropertyFeature::class)(User::factory()->admin()->create(), $setup['property'], PlatformFeature::MarketCalendar, false), 1],
    'a calendar it does not use changes' => [fn (array $setup) => app(DeleteMarketDate::class)($setup['user'], MarketDate::factory()->create()), 0],
]);
