<?php

use App\Actions\Channels\IngestChannelBooking;
use App\Enums\PaymentMethodType;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Notifications\ChannelBookingCancelled;
use App\Notifications\ConnectionProblemNotification;
use App\Services\Channels\ChannelActionResult;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../Support/ChannelBooking.php';

beforeEach(function () {
    Notification::fake();
    fakeChannexAck();
    $this->setup = channelBookingSetup();
    $this->ingest = fn (array $rooms, array $attributes = []): ChannelActionResult => app(IngestChannelBooking::class)(storeChannelRevision($this->setup, ['rooms' => $rooms, ...$attributes]));
    $this->modify = fn (array $rooms, array $attributes = []): ChannelActionResult => ($this->ingest)($rooms, ['status' => 'modified', ...$attributes]);
    $this->statuses = fn (): array => Reservation::query()->sole()->units()->orderBy('id')->get()->map(fn (ReservationUnit $unit): string => $unit->status->value)->all();
    $this->assertNoGuess = fn () => Notification::assertNotSentTo($this->setup['user'], ConnectionProblemNotification::class);
});

test('removing the first room cancels that room when its price or dates differ', function (array $first) {
    ($this->ingest)([channelRevisionRoom($first), channelRevisionRoom()]);

    expect(($this->modify)([channelRevisionRoom()])->ok)->toBeTrue()
        ->and(($this->statuses)())->toBe(['cancelled', 'confirmed']);
    ($this->assertNoGuess)();
})->with([
    'another price' => [['amount' => '260.00']],
    'other dates' => [['checkin_date' => '2026-10-21', 'checkout_date' => '2026-10-23']],
]);

test('a kept room whose price changed is still found by its dates', function () {
    ($this->ingest)([channelRevisionRoom(['checkin_date' => '2026-10-21', 'checkout_date' => '2026-10-23']), channelRevisionRoom()]);

    ($this->modify)([channelRevisionRoom(['amount' => '180.00'])]);

    expect(($this->statuses)())->toBe(['cancelled', 'confirmed']);
    ($this->assertNoGuess)();
});

test('removing one of two identical rooms tells staff which room was cancelled', function () {
    $this->setup['property']->settings->update(['auto_assign_rooms' => true]);
    Room::factory()->for($this->setup['property'])->count(2)->sequence(['number' => '901'], ['number' => '902'])->create(['room_type_id' => $this->setup['roomType']->id]);
    ($this->ingest)([channelRevisionRoom(), channelRevisionRoom()]);
    $number = Reservation::query()->sole()->units()->orderByDesc('id')->firstOrFail()->nights()->firstOrFail()->room->number;

    ($this->modify)([channelRevisionRoom()]);

    expect(($this->statuses)())->toBe(['confirmed', 'cancelled']);
    Notification::assertSentTo(
        $this->setup['user'],
        ConnectionProblemNotification::class,
        fn (ConnectionProblemNotification $notification): bool => str_contains(json_encode($notification->toArray($this->setup['user'])), $number),
    );
});

test('a checked-in room is kept when one of two identical rooms is removed', function () {
    ($this->ingest)([channelRevisionRoom(), channelRevisionRoom()]);
    Reservation::query()->sole()->units()->orderByDesc('id')->firstOrFail()->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

    expect(($this->modify)([channelRevisionRoom()])->ok)->toBeTrue()
        ->and(($this->statuses)())->toBe(['cancelled', 'checked_in']);
});

test('changing the dates of the first of two identical rooms keeps both units in place', function () {
    ($this->ingest)([channelRevisionRoom(), channelRevisionRoom()]);

    ($this->modify)([channelRevisionRoom(['checkout_date' => '2026-10-23', 'amount' => '300.00']), channelRevisionRoom()]);

    $departures = Reservation::query()->sole()->units()->orderBy('id')->get()->map(fn (ReservationUnit $unit): string => $unit->departure_date->toDateString())->all();
    expect($departures)->toBe(['2026-10-23', '2026-10-22'])
        ->and(($this->statuses)())->toBe(['confirmed', 'confirmed']);
    ($this->assertNoGuess)();
});

test('a room the OTA marks as cancelled is removed', function () {
    ($this->ingest)([channelRevisionRoom(['amount' => '260.00']), channelRevisionRoom()]);

    ($this->modify)([channelRevisionRoom(['amount' => '260.00', 'is_cancelled' => true]), channelRevisionRoom()]);

    expect(($this->statuses)())->toBe(['cancelled', 'confirmed']);
    ($this->assertNoGuess)();
});

test('a modified booking whose rooms are all cancelled is a cancellation', function () {
    ($this->ingest)([channelRevisionRoom()]);

    expect(($this->modify)([channelRevisionRoom(['is_cancelled' => true])])->ok)->toBeTrue()
        ->and(Reservation::query()->sole()->status)->toBe(ReservationStatus::Cancelled);
    Notification::assertSentTo($this->setup['user'], ChannelBookingCancelled::class);
});

test('a booking of one room moves to another rate plan', function () {
    ($this->ingest)([channelRevisionRoom()]);
    $plan = RatePlan::factory()->for($this->setup['property'])->create();
    $plan->roomTypes()->attach($this->setup['roomType']);
    $this->setup['channelProperty']->ratePlanMappings()->create(['room_type_id' => $this->setup['roomType']->id, 'rate_plan_id' => $plan->id, 'external_rate_plan_id' => 'plan-2']);

    expect(($this->modify)([channelRevisionRoom(['rate_plan_id' => 'plan-2'])])->ok)->toBeTrue()
        ->and(($this->statuses)())->toBe(['cancelled', 'confirmed'])
        ->and(Reservation::query()->sole()->status)->toBe(ReservationStatus::Confirmed);
    ($this->assertNoGuess)();
});

test('money the OTA collected follows each room when the rooms arrive in another order', function () {
    PaymentMethod::factory()->for($this->setup['property'])->create(['type' => PaymentMethodType::OtaCollected, 'requires_reference' => false]);
    ($this->ingest)([channelRevisionRoom(['amount' => '260.00']), channelRevisionRoom()]);
    $units = Reservation::query()->sole()->units()->orderBy('id')->pluck('id')->all();

    ($this->modify)([channelRevisionRoom(), channelRevisionRoom(['amount' => '260.00'])], ['payment_collect' => 'ota', 'amount' => '460.00']);

    $paid = Payment::query()->with('folio')->get()->mapWithKeys(fn (Payment $payment): array => [$payment->folio->reservation_unit_id => (string) $payment->amount])->all();
    expect($paid)->toEqual([$units[0] => '260.00', $units[1] => '200.00']);
});
