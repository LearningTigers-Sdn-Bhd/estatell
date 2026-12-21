<?php

use App\Models\BookingSource;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Models\Reservation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->property = Property::factory()->create();
    $this->booking = OtaChannel::factory()->create(['code' => 'booking_com', 'name' => 'Booking.com', 'channex_code' => 'BookingCom']);
    $this->traveloka = OtaChannel::factory()->create(['code' => 'traveloka', 'name' => 'Traveloka']);
    $this->other = OtaChannel::factory()->other()->create();
    $this->onOther = fn (string $name, array $attributes = []): BookingSource => BookingSource::factory()
        ->for($this->property)->ota($this->other, $name)->create($attributes);
    $this->migrate = fn () => (include database_path('migrations/2026_12_21_033737_move_booking_sources_from_other_to_their_ota_channel.php'))->up();
});

test('a source named after a Channex code moves to its channel with its bookings and settings', function () {
    $source = ($this->onOther)('BookingCom', ['ota_commission_percent' => '15.00', 'is_active' => false, 'sort_order' => 7]);
    $reservation = Reservation::factory()->for($this->property)->create(['booking_source_id' => $source->id]);

    ($this->migrate)();

    expect($source->refresh())
        ->name->toBe('Booking.com')
        ->ota_channel_id->toBe($this->booking->id)
        ->uses_channel_logo->toBeTrue()
        ->ota_commission_percent->toBe('15.00')
        ->is_active->toBeFalse()
        ->sort_order->toBe(7)
        ->and($reservation->refresh()->booking_source_id)->toBe($source->id);
});

test('a source named after a channel moves, and other names stay on Other', function () {
    $traveloka = ($this->onOther)('traveloka');
    $ota = ($this->onOther)('OTA');

    ($this->migrate)();

    expect($traveloka->refresh())->ota_channel_id->toBe($this->traveloka->id)->name->toBe('Traveloka')
        ->and($ota->refresh())->ota_channel_id->toBe($this->other->id)->uses_channel_logo->toBeFalse();
});

test('a property that already has the real channel keeps both sources', function () {
    $real = BookingSource::factory()->for($this->property)->ota($this->booking)->create();
    $wrong = ($this->onOther)('BookingCom');

    ($this->migrate)();

    expect($wrong->refresh())->ota_channel_id->toBe($this->other->id)->name->toBe('BookingCom')
        ->and($real->refresh()->ota_channel_id)->toBe($this->booking->id);
});

test('of two wrong sources only the oldest moves, and it keeps its name while the channel name is taken', function () {
    $first = ($this->onOther)('BookingCom');
    $second = ($this->onOther)('Booking.com');

    ($this->migrate)();

    expect($first->refresh())->ota_channel_id->toBe($this->booking->id)->name->toBe('BookingCom')
        ->and($second->refresh()->ota_channel_id)->toBe($this->other->id);
});

test('deleted sources stay, and do not stop another one from moving', function () {
    $deletedWrong = ($this->onOther)('Traveloka');
    $deletedWrong->delete();
    BookingSource::factory()->for($this->property)->ota($this->booking)->create()->delete();
    $source = ($this->onOther)('BookingCom');

    ($this->migrate)();

    expect($deletedWrong->refresh()->ota_channel_id)->toBe($this->other->id)
        ->and($source->refresh())->ota_channel_id->toBe($this->booking->id)->name->toBe('Booking.com');
});

test('a badge the property chose is kept', function () {
    Storage::fake(config('filesystems.public_media'));
    $letters = ($this->onOther)('BookingCom', ['badge_letters' => 'BC']);
    $logo = ($this->onOther)('Traveloka');
    $logo->addMedia(UploadedFile::fake()->image('logo.png', 100, 100))->toMediaCollection(BookingSource::LOGO);

    ($this->migrate)();

    expect($letters->refresh())->ota_channel_id->toBe($this->booking->id)->uses_channel_logo->toBeFalse()->badge_letters->toBe('BC')
        ->and($logo->refresh())->ota_channel_id->toBe($this->traveloka->id)->uses_channel_logo->toBeFalse();
});
