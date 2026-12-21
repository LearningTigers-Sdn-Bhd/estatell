<?php

use App\Actions\Reservations\BookingSourceLogoFailedException;
use App\Data\Reservations\BookingSourceBadgeData;
use App\Enums\DefaultRoleEnum;
use App\Models\BookingSource;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Storage::fake(config('filesystems.public_media'));
    $this->owner = User::factory()->owner()->create();
    $this->property = $this->owner->property;
    $this->url = fn (string $name, mixed ...$parameters): string => route("settings.booking-sources.{$name}", [$this->property->code, ...$parameters]);
    $this->payload = fn (array $overrides = []): array => [
        'name' => 'Agoda',
        'type' => 'direct',
        'badge_icon' => null,
        'badge_letters' => 'A',
        'badge_color' => 'red',
        'is_active' => '1',
        ...$overrides,
    ];
    $this->withLogo = function (array $attributes = []): BookingSource {
        $source = BookingSource::factory()->for($this->property)->create($attributes);
        $source->addMedia(UploadedFile::fake()->image('logo.png', 200, 200))->toMediaCollection(BookingSource::LOGO);

        return $source->refresh();
    };
    /** A PNG with a good header, so validation passes, but no image data to decode. */
    $this->brokenLogo = function (): UploadedFile {
        $whole = UploadedFile::fake()->image('logo.png', 200, 200);

        return UploadedFile::fake()->createWithContent('logo.png', substr((string) $whole->getContent(), 0, 40));
    };
});

test('a new source is created with its logo as a small square, and keeps its letters under it', function () {
    $this->actingAs($this->owner)
        ->post(($this->url)('store'), ($this->payload)(['badge_logo' => UploadedFile::fake()->image('logo.png', 512, 512)]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Agoda created.']);

    $source = BookingSource::query()->where('name', 'Agoda')->sole();
    $size = getimagesize($source->getFirstMedia(BookingSource::LOGO)->getPath('thumb'));

    expect([$size[0], $size[1], $size['mime']])->toBe([128, 128, 'image/webp'])
        ->and($source->badge_letters)->toBe('A');

    $this->get(($this->url)('index'))->assertInertia(fn (Assert $page) => $page
        ->where('sources.0.badge.logoUrl', $source->logoUrl())
        ->where('sources.0.logoOriginalUrl', $source->logoOriginalUrl()));
});

test('an edit replaces the logo, keeps it when none is sent, and removes it when asked', function () {
    $source = ($this->withLogo)();
    $first = $source->logoUrl();
    $save = fn (array $overrides = []) => $this->actingAs($this->owner)
        ->post(($this->url)('update', $source), ($this->payload)(['_method' => 'put', 'remove_badge_logo' => '0', ...$overrides]))
        ->assertSessionHasNoErrors();

    $save();
    expect($source->refresh()->logoUrl())->toBe($first);

    $save(['badge_logo' => UploadedFile::fake()->image('logo.jpg', 300, 300)]);
    expect($source->refresh()->getMedia(BookingSource::LOGO))->toHaveCount(1)
        ->and($source->logoUrl())->not->toBe($first);

    $save(['remove_badge_logo' => '1']);
    expect($source->refresh()->logoUrl())->toBeNull()->and($source->badge_letters)->toBe('A');

    $logged = Activity::query()->where('event', 'booking_source.updated')->where('properties->changed', '["badge_logo"]')->count();
    $save(['remove_badge_logo' => '1']);

    expect($logged)->toBe(2)
        ->and(Activity::query()->where('event', 'booking_source.updated')->where('properties->changed', '["badge_logo"]')->count())->toBe(2);
});

test('a system source can have a logo', function () {
    $walkIn = BookingSource::factory()->walkIn()->for($this->property)->create();

    $this->actingAs($this->owner)
        ->post(($this->url)('update', $walkIn), ($this->payload)(['_method' => 'put', 'badge_logo' => UploadedFile::fake()->image('logo.png', 100, 100)]))
        ->assertSessionHasNoErrors();

    expect($walkIn->refresh()->logoUrl())->not->toBeNull();
});

test('a file that is not a small PNG or JPEG is refused and nothing is saved', function (Closure $file) {
    $this->actingAs($this->owner)
        ->post(($this->url)('store'), ($this->payload)(['badge_logo' => $file()]))
        ->assertSessionHasErrors('badge_logo');

    expect($this->property->bookingSources()->count())->toBe(0);
})->with([
    'a PDF' => [fn () => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf')],
    'an SVG' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
    'over 1 MB' => [fn () => UploadedFile::fake()->image('logo.png', 100, 100)->size(1025)],
    'over 2000 pixels' => [fn () => UploadedFile::fake()->image('logo.png', 2001, 10)],
]);

test('a new source stays created when its logo cannot be read, and staff are told', function () {
    Exceptions::fake();

    $this->actingAs($this->owner)
        ->post(($this->url)('store'), ($this->payload)(['badge_logo' => ($this->brokenLogo)()]))
        ->assertRedirect(($this->url)('index'))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Agoda created, but its logo could not be saved. Edit it to try again.']);

    Exceptions::assertReported(BookingSourceLogoFailedException::class);
    $source = BookingSource::query()->where('name', 'Agoda')->sole();
    expect($source->getMedia(BookingSource::LOGO))->toHaveCount(0);
});

test('an edit whose logo cannot be read saves the other fields and keeps the old logo', function () {
    Exceptions::fake();
    $source = ($this->withLogo)();
    $before = $source->logoUrl();

    $this->actingAs($this->owner)
        ->post(($this->url)('update', $source), ($this->payload)(['_method' => 'put', 'name' => 'Trip', 'badge_logo' => ($this->brokenLogo)()]))
        ->assertRedirect(($this->url)('index'))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Trip saved, but its logo could not be changed. Edit it to try again.']);

    Exceptions::assertReported(BookingSourceLogoFailedException::class);
    expect($source->refresh()->name)->toBe('Trip')
        ->and($source->getMedia(BookingSource::LOGO))->toHaveCount(1)
        ->and($source->logoUrl())->toBe($before)
        ->and(Activity::query()->where('properties->changed', '["badge_logo"]')->count())->toBe(0);
});

test('a logo needs settings.manage and a source of the same property', function () {
    $theirs = BookingSource::factory()->create();
    $mine = BookingSource::factory()->for($this->property)->create();
    $payload = fn (): array => ($this->payload)(['_method' => 'put', 'badge_logo' => UploadedFile::fake()->image('logo.png', 100, 100)]);

    $this->actingAs($this->owner)->post(($this->url)('update', $theirs), $payload())->assertNotFound();
    $this->actingAs(User::factory()->for($this->property)->withRole(DefaultRoleEnum::FrontDesk)->create())
        ->post(($this->url)('update', $mine), $payload())->assertForbidden();

    expect($theirs->refresh()->logoUrl())->toBeNull()->and($mine->refresh()->logoUrl())->toBeNull();
});

test('the reservations list and page show the logo, and logos add no query per source', function () {
    PropertySetting::factory()->for($this->property)->create();
    $source = ($this->withLogo)();
    $reservation = Reservation::factory()->for($this->property)->create(['booking_source_id' => $source->id]);
    ReservationUnit::factory()->for($reservation)->create(['property_id' => $this->property->id]);

    $this->actingAs($this->owner)
        ->get(route('reservations.index', $this->property->code))
        ->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.source.logoUrl', $source->logoUrl()));
    $this->get(route('reservations.show', [$this->property->code, $reservation->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('reservation.source.logoUrl', $source->logoUrl()));

    ($this->withLogo)();
    Model::preventLazyLoading();

    try {
        DB::enableQueryLog();
        BookingSource::query()->with('media')->get()->map(BookingSourceBadgeData::fromModel(...));
        expect(DB::getQueryLog())->toHaveCount(2);
    } finally {
        Model::preventLazyLoading(false);
    }
});
