<?php

use App\Actions\Channels\IngestChannelBooking;
use App\Enums\ChannelPropertyStatus;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Models\BookingSource;
use App\Models\BusinessDate;
use App\Models\ChannelConnection;
use App\Models\OtaChannel;
use App\Models\PropertyOtaCredential;
use App\Models\Reservation;
use App\Models\RoomRevenuePolicy;
use App\Models\TransactionCode;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/ChannelBooking.php';

beforeEach(function () {
    Queue::fake();
    fakeChannexAck();
    $this->setup = channelBookingSetup();
    app(IngestChannelBooking::class)(storeChannelRevision($this->setup, ['rooms' => [channelRevisionRoom(), channelRevisionRoom()]]));
    $this->reservation = Reservation::query()->sole();
    $this->unitIds = $this->reservation->units()->orderBy('id')->pluck('id')->all();

    $this->send = fn (string $route, array $data = [], array $parameters = []): TestResponse => $this->actingAs($this->setup['user'])
        ->post(route($route, ['property' => $this->setup['property']->code, 'reservation' => $this->reservation->id, ...$parameters]), $data);
    $this->confirmed = fn (): int => $this->reservation->units()->where('status', UnitStatus::Confirmed)->count();
    $this->useSource = fn (BookingSource $source, ?string $reference) => $this->reservation->forceFill(['booking_source_id' => $source->id, 'external_reference' => $reference])->save();
});

test('the cancel reservation form names the OTA and its booking number for a channel booking', function () {
    ($this->send)('reservations.cancel-preview')
        ->assertOk()
        ->assertJsonPath('otaNotice', ['otaName' => 'Booking.com', 'bookingNumber' => '9996013801', 'propertyId' => null, 'isLinked' => true]);
});

test('the notice shows the ID of the hotel on the OTA, from the connection before the login the owner handed over', function () {
    $channel = OtaChannel::query()->where('name', 'Booking.com')->sole();
    PropertyOtaCredential::factory()->create(['property_id' => $this->setup['property']->id, 'ota_channel_id' => $channel->id, 'property_code' => '555']);
    ChannelConnection::factory()->create(['ota_channel_id' => $channel->id, 'settings' => ['hotel_id' => 'another-hotel']]);

    ($this->send)('reservations.cancel-preview')->assertJsonPath('otaNotice.propertyId', '555');

    ChannelConnection::factory()->create(['channel_property_id' => $this->setup['channelProperty']->id, 'ota_channel_id' => $channel->id, 'settings' => ['hotel_id' => '1234567']]);

    ($this->send)('reservations.cancel-preview')->assertJsonPath('otaNotice.propertyId', '1234567');
});

test('a channel booking is not linked once the property is off the channel manager', function () {
    $this->setup['channelProperty']->update(['status' => ChannelPropertyStatus::NotSynced]);

    ($this->send)('reservations.cancel-preview')->assertJsonPath('otaNotice.isLinked', false);
});

test('an OTA booking typed in by hand shows its reference and is not linked', function () {
    $other = OtaChannel::query()->where('is_other', true)->sole();
    $manual = Reservation::factory()->create([
        'property_id' => $this->setup['property']->id,
        'booking_source_id' => BookingSource::factory()->for($this->setup['property'])->ota($other, 'Traveloka')->create()->id,
        'external_reference' => 'TVL-77',
    ]);

    ($this->send)('reservations.cancel-preview', parameters: ['reservation' => $manual->id])
        ->assertJsonPath('otaNotice', ['otaName' => 'Traveloka', 'bookingNumber' => 'TVL-77', 'propertyId' => null, 'isLinked' => false]);
});

test('a booking not made on an OTA has no notice and cancels without a confirmation', function () {
    ($this->useSource)(BookingSource::factory()->for($this->setup['property'])->create(), null);

    ($this->send)('reservations.cancel-preview')->assertJsonPath('otaNotice', null);
    ($this->send)('reservations.cancel', ['unit_ids' => $this->unitIds, 'cancelled_on_ota' => true])->assertSessionHasNoErrors();

    expect(($this->confirmed)())->toBe(0)
        ->and(Activity::query()->where('event', 'reservation.cancelled')->sole()->properties['cancelled_on_ota'])->toBeFalse();
});

test('cancelling an OTA reservation is refused until staff confirm it is cancelled there', function () {
    ($this->send)('reservations.cancel', ['unit_ids' => $this->unitIds])
        ->assertSessionHasErrors(['cancelled_on_ota' => 'Cancel it on Booking.com first.']);
    expect(($this->confirmed)())->toBe(2);

    ($this->send)('reservations.cancel', ['unit_ids' => $this->unitIds, 'cancelled_on_ota' => true])->assertSessionHasNoErrors();

    $log = Activity::query()->where('event', 'reservation.cancelled')->sole();
    expect(($this->confirmed)())->toBe(0)
        ->and($log->causer_id)->toBe($this->setup['user']->id)
        ->and($log->properties['cancelled_on_ota'])->toBeTrue();
});

test('cancelling one unit of an OTA booking is refused until staff confirm it is removed there', function () {
    $unit = ['unit' => $this->unitIds[0]];

    ($this->send)('reservations.units.cancel-preview', parameters: $unit)
        ->assertJsonPath('otaNotice.otaName', 'Booking.com')
        ->assertJsonPath('isLastLiveUnit', false);
    ($this->send)('reservations.units.cancel', ['cancelled_on_ota' => false], $unit)->assertSessionHasErrors('cancelled_on_ota');
    expect(($this->confirmed)())->toBe(2);

    ($this->send)('reservations.units.cancel', ['cancelled_on_ota' => true], $unit)->assertSessionHasNoErrors();

    expect(($this->confirmed)())->toBe(1)
        ->and(Activity::query()->where('event', 'reservation.unit_cancelled')->sole()->properties['cancelled_on_ota'])->toBeTrue();
    ($this->send)('reservations.units.cancel-preview', parameters: ['unit' => $this->unitIds[1]])->assertJsonPath('isLastLiveUnit', true);
});

test('a no-show of an OTA booking has no notice and needs no confirmation', function () {
    $property = $this->setup['property'];
    TransactionCode::factory()->for($property)->system(SystemTransactionCode::NoShowRevenue)->create();
    RoomRevenuePolicy::factory()->for($property)->fixed('75.00')->forCode(SystemTransactionCode::NoShowRevenue, PolicyScope::WholeStay)->create();
    $this->travelTo('2026-10-20 12:00');
    BusinessDate::query()->where('property_id', $property->id)->update(['date' => '2026-10-20']);
    $unit = ['unit' => $this->unitIds[0]];

    ($this->send)('reservations.units.no-show-preview', parameters: $unit)->assertOk()->assertJsonPath('error', null)->assertJsonPath('otaNotice', null);
    ($this->send)('reservations.units.no-show', parameters: $unit)->assertSessionHasNoErrors();

    expect($this->reservation->units()->find($this->unitIds[0])->status)->toBe(UnitStatus::NoShow);
});
