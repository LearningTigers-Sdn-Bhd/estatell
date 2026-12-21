<?php

use App\Models\BookingSource;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationView;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->property = Property::factory()->create();
    $this->booking = OtaChannel::factory()->create(['code' => 'booking_com', 'name' => 'Booking.com', 'channex_code' => 'BookingCom']);
    $this->traveloka = OtaChannel::factory()->create(['code' => 'traveloka', 'name' => 'Traveloka']);
    $this->other = OtaChannel::factory()->other()->create();
    $this->onOther = fn (string $name, array $attributes = []): BookingSource => BookingSource::factory()
        ->for($this->property)->ota($this->other, $name)->create($attributes);
    $this->onReal = fn (array $attributes = []): BookingSource => BookingSource::factory()
        ->for($this->property)->ota($this->booking)->create($attributes);
    $this->book = fn (BookingSource $source): Reservation => Reservation::factory()->for($this->property)->create(['booking_source_id' => $source->id]);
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

test('a used source takes the place of an empty, unchanged source on the real channel', function () {
    $real = ($this->onReal)(['sort_order' => 2]);
    $used = ($this->onOther)('BookingCom', ['sort_order' => 5, 'badge_color' => 'gray', 'ota_commission_percent' => '15.00']);
    $reservation = ($this->book)($used);
    $view = ReservationView::factory()->for($this->property)->create();
    DB::table('reservation_view_booking_sources')->insert(['reservation_view_id' => $view->id, 'booking_source_id' => $real->id]);

    ($this->migrate)();

    expect($real->refresh()->trashed())->toBeTrue()
        ->and($used->refresh())
        ->name->toBe('Booking.com')
        ->ota_channel_id->toBe($this->booking->id)
        ->uses_channel_logo->toBeTrue()
        ->sort_order->toBe(2)
        ->ota_commission_percent->toBe('15.00')
        ->and($used->badge_color->value)->toBe('blue')
        ->and($reservation->refresh()->booking_source_id)->toBe($used->id)
        ->and(DB::table('reservation_view_booking_sources')->pluck('booking_source_id')->all())->toBe([$used->id]);
});

test('the source that takes the place of another is on when either one was on', function (bool $realActive, bool $usedActive, bool $expected) {
    ($this->onReal)(['is_active' => $realActive]);
    $used = ($this->onOther)('BookingCom', ['is_active' => $usedActive]);
    ($this->book)($used);

    ($this->migrate)();

    expect($used->refresh())->ota_channel_id->toBe($this->booking->id)->is_active->toBe($expected);
})->with([
    'only the real one' => [true, false, true],
    'only the used one' => [false, true, true],
    'neither' => [false, false, false],
]);

test('when both stay, the real one takes the commission only when it has none', function (string $real, string $other, string $expected) {
    $realSource = ($this->onReal)(['ota_commission_percent' => $real]);
    ($this->book)($realSource);
    $otherSource = ($this->onOther)('BookingCom', ['ota_commission_percent' => $other]);
    ($this->book)($otherSource);

    ($this->migrate)();

    expect($realSource->refresh()->ota_commission_percent)->toBe($expected)
        ->and($otherSource->refresh())->ota_channel_id->toBe($this->other->id)->ota_commission_percent->toBe($other);
})->with([
    'none on the real one' => ['0.00', '15.00', '15.00'],
    'its own' => ['12.00', '15.00', '12.00'],
    'none on both' => ['0.00', '0.00', '0.00'],
]);

test('both sources stay when the real one has bookings or its own settings', function (Closure $arrange) {
    $real = ($this->onReal)();
    $arrange->call($this, $real);
    $used = ($this->onOther)('BookingCom');
    ($this->book)($used);

    ($this->migrate)();

    expect($real->refresh()->trashed())->toBeFalse()
        ->and($used->refresh())->ota_channel_id->toBe($this->other->id)->name->toBe('BookingCom');
})->with([
    'a booking' => [function (BookingSource $real): void {
        ($this->book)($real);
    }],
    'a commission' => [function (BookingSource $real): void {
        $real->update(['ota_commission_percent' => '12.00']);
    }],
    'a name' => [function (BookingSource $real): void {
        $real->update(['name' => 'BDC']);
    }],
    'letters' => [function (BookingSource $real): void {
        $real->update(['badge_letters' => 'BC']);
    }],
    'a color' => [function (BookingSource $real): void {
        $real->update(['badge_color' => 'pink']);
    }],
    'a logo' => [function (BookingSource $real): void {
        Storage::fake(config('filesystems.public_media'));
        $real->addMedia(UploadedFile::fake()->image('logo.png', 100, 100))->toMediaCollection(BookingSource::LOGO);
    }],
]);

test('running the migration again changes nothing', function () {
    ($this->onReal)();
    ($this->book)(($this->onOther)('BookingCom'));
    $state = fn (): array => BookingSource::query()->withTrashed()->orderBy('id')->get(['id', 'name', 'ota_channel_id', 'sort_order', 'deleted_at'])->toArray();

    ($this->migrate)();
    $after = $state();
    ($this->migrate)();

    expect($state())->toBe($after);
});

test('two empty sources both stay', function () {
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
