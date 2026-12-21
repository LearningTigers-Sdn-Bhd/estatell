<?php

use App\Actions\Reservations\BookingSourceLogoFailedException;
use App\Actions\Reservations\CreateBookingSource;
use App\Actions\Reservations\EnsureOtaBookingSource;
use App\Actions\Reservations\UpdateBookingSource;
use App\Data\Reservations\BookingSourceBadgeData;
use App\Enums\BookingSourceIcon;
use App\Enums\BookingSourceType;
use App\Models\BookingSource;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\StayView\StayViewQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(config('filesystems.public_media'));
    $this->owner = User::factory()->owner()->create();
    $this->property = $this->owner->property;
    $this->logo = fn (): UploadedFile => UploadedFile::fake()->image('logo.png', 200, 200);
    $this->agoda = OtaChannel::factory()->create(['code' => 'agoda', 'name' => 'Agoda']);
    $this->agoda->addMedia(($this->logo)())->toMediaCollection(OtaChannel::LOGO);
    $this->agoda->refresh();
    $this->other = OtaChannel::factory()->other()->create();
    $this->source = fn (array $attributes = [], ?OtaChannel $channel = null): BookingSource => BookingSource::factory()
        ->for($this->property)->ota($channel ?? $this->agoda)->create($attributes);
    $this->withOwnLogo = function (BookingSource $source): BookingSource {
        $source->addMedia(($this->logo)())->toMediaCollection(BookingSource::LOGO);

        return $source->refresh();
    };
});

test('a source shows the channel logo, follows a new one, and falls back to its letters', function () {
    $source = ($this->source)();
    $first = $source->logoUrl();

    expect($first)->not->toBeNull()->toBe($this->agoda->logoUrl());

    $this->agoda->addMedia(($this->logo)())->usingFileName('new.png')->toMediaCollection(OtaChannel::LOGO);
    expect($source->refresh()->logoUrl())->not->toBeNull()->not->toBe($first);

    $this->agoda->clearMediaCollection(OtaChannel::LOGO);
    expect($source->refresh()->logoUrl())->toBeNull()->and($source->badge_letters)->toBe('A');
});

test('a source that does not use the channel logo shows its own badge', function () {
    $letters = ($this->source)(['uses_channel_logo' => false]);
    expect($letters->logoUrl())->toBeNull();

    $own = ($this->withOwnLogo)($letters);
    expect($own->logoUrl())->not->toBeNull()->not->toBe($this->agoda->logoUrl());
});

test('sources made from an OTA list or a booking use the channel logo, except on Other', function () {
    $ensure = app(EnsureOtaBookingSource::class);

    expect($ensure($this->property, $this->agoda)->uses_channel_logo)->toBeTrue()
        ->and($ensure($this->property, $this->other, 'Traveloka')->uses_channel_logo)->toBeFalse();
});

test('a new source uses the channel logo unless it has its own badge or no real channel', function (array $attributes, bool $uses) {
    $source = app(CreateBookingSource::class)($this->property, $this->owner, [
        'name' => 'New', 'type' => 'ota', 'ota_channel_id' => $this->agoda->id, ...array_map(fn (mixed $value): mixed => value($value), $attributes),
    ]);

    expect($source->refresh()->uses_channel_logo)->toBe($uses);
})->with([
    'by default' => [[], true],
    'turned off' => [['uses_channel_logo' => false], false],
    'own logo' => [['uses_channel_logo' => true, 'badge_logo' => fn () => UploadedFile::fake()->image('logo.png', 100, 100)], false],
    'on Other' => [['uses_channel_logo' => true, 'ota_channel_id' => fn () => OtaChannel::query()->where('is_other', true)->value('id')], false],
    'direct' => [['uses_channel_logo' => true, 'type' => 'direct', 'ota_channel_id' => null], false],
]);

test('a property overrides the channel logo and goes back to it, which removes its own logo', function () {
    $source = ($this->source)();
    $update = app(UpdateBookingSource::class);

    $update($this->owner, $source, ['uses_channel_logo' => false]);
    expect($source->refresh()->logoUrl())->toBeNull();

    $update($this->owner, $source, ['uses_channel_logo' => true]);
    $update($this->owner, $source, ['badge_logo' => ($this->logo)()]);
    expect($source->refresh()->uses_channel_logo)->toBeFalse()
        ->and($source->logoUrl())->toBe($source->getFirstMediaUrl(BookingSource::LOGO, 'thumb'));

    $update($this->owner, $source, ['uses_channel_logo' => true]);
    expect($source->refresh()->uses_channel_logo)->toBeTrue()
        ->and($source->getMedia(BookingSource::LOGO))->toHaveCount(0)
        ->and($source->logoUrl())->toBe($this->agoda->logoUrl());
});

test('a logo that cannot be read keeps the channel logo', function (Closure $save) {
    $whole = ($this->logo)();
    $broken = UploadedFile::fake()->createWithContent('logo.png', substr((string) $whole->getContent(), 0, 40));

    expect(fn () => $save->call($this, ['uses_channel_logo' => false, 'badge_logo' => $broken]))->toThrow(BookingSourceLogoFailedException::class);

    $source = BookingSource::query()->where('ota_channel_id', $this->agoda->id)->sole();
    expect($source->uses_channel_logo)->toBeTrue()->and($source->logoUrl())->toBe($this->agoda->logoUrl());
})->with([
    'on a new source' => [fn (array $attributes) => app(CreateBookingSource::class)($this->property, $this->owner, ['name' => 'Agoda', 'type' => 'ota', 'ota_channel_id' => $this->agoda->id, ...$attributes])],
    'on an edit' => [fn (array $attributes) => app(UpdateBookingSource::class)($this->owner, ($this->source)(), $attributes)],
]);

test('an edit that does not name the channel logo keeps the choice', function (bool $uses) {
    $source = ($this->source)(['uses_channel_logo' => $uses]);

    app(UpdateBookingSource::class)($this->owner, $source, ['name' => 'Agoda bookings']);

    expect($source->refresh()->uses_channel_logo)->toBe($uses);
})->with([true, false]);

test('moving an unused source to Direct or Other turns the channel logo off', function (Closure $attributes) {
    $source = ($this->source)();

    expect(app(UpdateBookingSource::class)($this->owner, $source, $attributes()))->toBeTrue()
        ->and($source->refresh()->uses_channel_logo)->toBeFalse();
})->with([
    'Direct' => [fn () => ['type' => 'direct']],
    'Other' => [fn () => ['uses_channel_logo' => true, 'ota_channel_id' => OtaChannel::query()->where('is_other', true)->value('id')]],
]);

test('asking for the channel logo on Other keeps its own logo', function () {
    $source = ($this->withOwnLogo)(($this->source)([], $this->other));

    app(UpdateBookingSource::class)($this->owner, $source, ['uses_channel_logo' => true]);

    expect($source->refresh()->uses_channel_logo)->toBeFalse()->and($source->getMedia(BookingSource::LOGO))->toHaveCount(1);
});

test('the reservations list, reservation page, settings and stay view show the channel logo', function () {
    PropertySetting::factory()->for($this->property)->create();
    $source = ($this->source)();
    $reservation = Reservation::factory()->for($this->property)->create(['booking_source_id' => $source->id]);
    $unit = ReservationUnit::factory()->for($reservation)->create(['property_id' => $this->property->id]);
    $url = $this->agoda->logoUrl();

    $this->actingAs($this->owner)->get(route('reservations.index', $this->property->code))
        ->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.source.logoUrl', $url));
    $this->get(route('reservations.show', [$this->property->code, $reservation->id]))
        ->assertInertia(fn (Assert $page) => $page->where('reservation.source.logoUrl', $url));
    $this->get(route('settings.booking-sources.index', $this->property->code))
        ->assertInertia(fn (Assert $page) => $page->where('sources.0.badge.logoUrl', $url)->where('sources.0.logoOriginalUrl', null));

    $stays = app(StayViewQuery::class)->stays($this->property, $unit->arrival_date, $unit->departure_date);
    expect($stays[0]->source->logoUrl)->toBe($url);
});

test('the Dialog data says which sources can use a channel logo, also on a channel that is off', function () {
    ($this->source)(['sort_order' => 1]);
    ($this->source)(['sort_order' => 2, 'name' => 'Traveloka'], $this->other);
    $this->agoda->update(['is_active' => false]);
    $url = $this->agoda->logoUrl();

    $this->actingAs($this->owner)->get(route('settings.booking-sources.index', $this->property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sources.0.canUseChannelLogo', true)
            ->where('sources.0.usesChannelLogo', true)
            ->where('sources.0.channelLogoUrl', $url)
            ->where('sources.1.canUseChannelLogo', false)
            ->where('sources.1.usesChannelLogo', false)
            ->has('channels', 1));

    $this->agoda->update(['is_active' => true]);
    $this->get(route('settings.booking-sources.index', $this->property->code))
        ->assertInertia(fn (Assert $page) => $page->where('channels', fn ($channels): bool => $channels->firstWhere('code', 'agoda')['logoUrl'] === $url));
});

test('staff override the channel logo with letters in the Dialog, and go back to it', function () {
    $source = ($this->source)();
    $save = fn (string $uses) => $this->actingAs($this->owner)
        ->post(route('settings.booking-sources.update', [$this->property->code, $source]), [
            '_method' => 'put', 'name' => 'Agoda', 'type' => 'ota', 'ota_channel_id' => $this->agoda->id, 'is_active' => '1',
            'badge_icon' => null, 'badge_letters' => 'AG', 'badge_color' => 'red', 'uses_channel_logo' => $uses,
        ])->assertSessionHasNoErrors();

    $save('0');
    expect($source->refresh()->logoUrl())->toBeNull()->and($source->badge_letters)->toBe('AG');

    $save('1');
    expect($source->refresh()->logoUrl())->toBe($this->agoda->logoUrl());
});

test('channel logos add no query per source', function () {
    ($this->source)();
    BookingSource::factory()->for(Property::factory())->ota($this->agoda)->create();
    Model::preventLazyLoading();

    try {
        DB::enableQueryLog();
        BookingSource::query()->with(['media', 'otaChannel.media'])->get()->map(BookingSourceBadgeData::fromModel(...));
        expect(DB::getQueryLog())->toHaveCount(4);
    } finally {
        Model::preventLazyLoading(false);
    }
});

test('the migration turns the channel logo on only for sources with the default badge', function () {
    $airbnb = OtaChannel::factory()->create(['code' => 'airbnb', 'name' => 'Airbnb']);
    $expected = [
        ($this->source)()->id => true,
        ($this->source)(['name' => 'My renamed source'], $airbnb)->id => false,
        ($this->source)(['name' => 'Renamed', 'badge_letters' => 'A'])->id => true,
        ($this->source)(['name' => 'Changed letter', 'badge_letters' => 'ZZ'])->id => false,
        ($this->source)(['name' => 'Icon', 'badge_icon' => BookingSourceIcon::Star, 'badge_letters' => null])->id => false,
        ($this->withOwnLogo)(($this->source)(['name' => 'Alogo', 'badge_letters' => 'A']))->id => false,
        ($this->source)(['name' => 'Traveloka'], $this->other)->id => false,
        BookingSource::factory()->for($this->property)->create(['type' => BookingSourceType::Direct])->id => false,
    ];
    BookingSource::query()->where('name', 'My renamed source')->update(['badge_letters' => 'X']);
    $migration = include database_path('migrations/2026_12_21_032452_add_uses_channel_logo_to_booking_sources_table.php');

    $migration->down();
    $migration->up();

    expect(BookingSource::query()->orderBy('id')->pluck('uses_channel_logo', 'id')->all())->toBe($expected);
});
