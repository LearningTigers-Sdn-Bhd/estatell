<?php

require_once __DIR__.'/../Support/CommissionSetup.php';

use App\Actions\Commissions\ChargeChannelManagerOnly;
use App\Actions\Commissions\RecordDueCommissions;
use App\Enums\CommissionEntryType;
use App\Enums\CommissionService;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelManagerPrice;
use App\Models\CommissionEntry;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;

/** A live Channel Manager only property with rooms, charged for the Channel Manager from `chargedFrom`. */
function channelManagerOnlyProperty(int $rooms = 12, ?string $chargedFrom = '2026-09-01'): Property
{
    $property = Property::factory()->live()->channelManagerOnly()->create();
    PropertySetting::factory()->for($property)->create();
    $roomType = RoomType::factory()->for($property)->create();
    Room::factory()->count($rooms)->create(['property_id' => $property->id, 'room_type_id' => $roomType->id]);

    if ($chargedFrom !== null) {
        startCommission($property->id, CommissionService::ChannelManager, $chargedFrom);
    }

    return $property;
}

/** An OTA booking through the Channel Manager that checks out on `departure`, for `amount` in the property's currency. */
function channelManagerOnlyBooking(Property $property, string $departure = '2026-09-20', string $amount = '500.00', UnitStatus $status = UnitStatus::Confirmed): Reservation
{
    $reservation = Reservation::factory()->ota()->create(['property_id' => $property->id]);
    ReservationUnit::factory()->create([
        'reservation_id' => $reservation->id,
        'arrival_date' => CarbonImmutable::parse($departure)->subDays(2)->toDateString(),
        'departure_date' => $departure,
        'status' => $status,
    ]);
    ChannelBookingRevision::factory()->create(['reservation_id' => $reservation->id, 'payload' => ['amount' => $amount, 'currency' => 'MYR']]);

    return $reservation;
}

function chargeSeptember(?Property $only = null): int
{
    return app(ChargeChannelManagerOnly::class)(CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-10-01'), $only);
}

test('a month charges the monthly fee, each room above the limit and a share of each OTA booking', function () {
    ChannelManagerPrice::factory()->create(['monthly_fee' => '99.00', 'included_rooms' => 10, 'extra_room_fee' => '10.00', 'booking_percent' => '2.00']);
    $property = channelManagerOnlyProperty(rooms: 12);
    $booking = channelManagerOnlyBooking($property);
    channelManagerOnlyBooking($property, departure: '2026-10-02');

    expect(chargeSeptember())->toBe(2);

    $fee = CommissionEntry::query()->where('type', CommissionEntryType::PlanFee)->sole();
    expect($fee->amount)->toBe('-119.00')
        ->and($fee->due_date->toDateString())->toBe('2026-10-01')
        ->and($fee->reason)->toBe('Channel Manager only, September 2026: monthly fee MYR 99.00, 2 rooms above 10 × MYR 10.00');

    $share = CommissionEntry::query()->where('type', CommissionEntryType::Commission)->sole();
    expect($share->reservation_id)->toBe($booking->id)
        ->and($share->base_amount)->toBe('500.00')
        ->and($share->rate)->toBe('2.00')
        ->and($share->amount)->toBe('-10.00');
});

test('running a month twice charges it once', function () {
    ChannelManagerPrice::factory()->create(['booking_percent' => '2.00']);
    $property = channelManagerOnlyProperty();
    channelManagerOnlyBooking($property);

    expect(chargeSeptember())->toBe(2)
        ->and(chargeSeptember())->toBe(0)
        ->and(CommissionEntry::query()->count())->toBe(2);
});

test('the monthly fee is cut to the days the property is charged', function () {
    ChannelManagerPrice::factory()->create(['monthly_fee' => '90.00', 'included_rooms' => null]);
    channelManagerOnlyProperty(chargedFrom: '2026-09-21');

    chargeSeptember();

    $fee = CommissionEntry::query()->sole();
    expect($fee->amount)->toBe('-30.00')
        ->and($fee->reason)->toEndWith('10 of 30 days');
});

test('nothing is charged without a charging period, a price or the Channel Manager only product', function (string $case) {
    if ($case !== 'no price') {
        ChannelManagerPrice::factory()->create(['booking_percent' => '2.00']);
    }

    $property = channelManagerOnlyProperty(chargedFrom: $case === 'no period' ? null : '2026-09-01');
    channelManagerOnlyBooking($property);

    if ($case === 'full PMS') {
        $property->update(['product' => 'full_pms']);
    }

    expect(chargeSeptember())->toBe(0)
        ->and(CommissionEntry::query()->count())->toBe(0);
})->with(['no period', 'no price', 'full PMS']);

test('a cancelled OTA booking pays no share', function () {
    ChannelManagerPrice::factory()->create(['monthly_fee' => '0.00', 'booking_percent' => '2.00']);
    $property = channelManagerOnlyProperty();
    channelManagerOnlyBooking($property, status: UnitStatus::Cancelled);

    expect(chargeSeptember())->toBe(0);
});

test("a property's own price replaces the platform default", function () {
    ChannelManagerPrice::factory()->create(['monthly_fee' => '99.00', 'included_rooms' => null]);
    $property = channelManagerOnlyProperty();
    ChannelManagerPrice::factory()->create(['property_id' => $property->id, 'monthly_fee' => '49.00', 'included_rooms' => null]);

    chargeSeptember();

    expect(CommissionEntry::query()->sole()->amount)->toBe('-49.00');
});

test('the per-stay Channel Manager commission skips Channel Manager only properties', function () {
    $reservation = channelCommissionReservation();
    commissionFolioLine($reservation, SystemTransactionCode::RoomRevenue, '300.00');
    endCommissionStay($reservation);
    $reservation->property->update(['product' => 'channel_manager_only']);

    app(RecordDueCommissions::class)();

    expect(CommissionEntry::query()->count())->toBe(0);
});

test('a platform admin sets the default price and a property its own, each from today or later', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = channelManagerOnlyProperty();
    $price = ['monthly_fee' => '99', 'included_rooms' => 10, 'extra_room_fee' => '10', 'booking_percent' => '1.5', 'effective_from' => '2026-11-01'];

    $this->actingAs($admin)
        ->post(route('admin.settings.commissions.channel-manager-prices.store'), $price)
        ->assertRedirect(route('admin.settings.commissions'));
    $this->post(route('admin.properties.commissions.channel-manager-prices.store', $property->code), [...$price, 'included_rooms' => null])
        ->assertRedirect(route('admin.properties.commissions', $property->code));
    $this->post(route('admin.settings.commissions.channel-manager-prices.store'), $price)->assertSessionHasErrors('effective_from');
    $this->post(route('admin.settings.commissions.channel-manager-prices.store'), [...$price, 'effective_from' => '2026-10-13'])->assertSessionHasErrors('effective_from');

    expect(ChannelManagerPrice::query()->platform()->sole()->only(['monthly_fee', 'included_rooms', 'booking_percent']))->toBe(['monthly_fee' => '99.00', 'included_rooms' => 10, 'booking_percent' => '1.50'])
        ->and(ChannelManagerPrice::query()->where('property_id', $property->id)->sole()->included_rooms)->toBeNull();

    $this->get(route('admin.properties.commissions', $property->code))
        ->assertInertia(fn ($page) => $page
            ->where('channelManagerOnly.rooms', 12)
            ->where('channelManagerOnly.isOwn', false)
            ->where('channelManagerOnly.current', null)
            ->has('channelManagerOnly.ownPrices', 1));

    $this->actingAs(User::factory()->create())->post(route('admin.settings.commissions.channel-manager-prices.store'), $price)->assertNotFound();
});
