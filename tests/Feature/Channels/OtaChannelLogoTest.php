<?php

use App\Actions\Channels\OtaChannelLogoFailedException;
use App\Data\Channels\OtaChannelData;
use App\Models\OtaChannel;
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
    $this->admin = User::factory()->admin()->withTwoFactor()->create();
    $this->withLogo = function (array $attributes = []): OtaChannel {
        $channel = OtaChannel::factory()->create($attributes);
        $channel->addMedia(UploadedFile::fake()->image('logo.png', 200, 200))->toMediaCollection(OtaChannel::LOGO);

        return $channel->refresh();
    };
    /** A PNG with a good header, so validation passes, but no image data to decode. */
    $this->brokenLogo = function (): UploadedFile {
        $whole = UploadedFile::fake()->image('logo.png', 200, 200);

        return UploadedFile::fake()->createWithContent('logo.png', substr((string) $whole->getContent(), 0, 40));
    };
    $this->logoEvents = fn (): array => Activity::query()->whereLike('event', 'ota_channel.logo_%')->orderBy('id')->pluck('event')->all();
});

test('a new channel is added with its logo as a small square, and the list shows it', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.channels.store'), ['name' => 'Trip.com', 'logo' => UploadedFile::fake()->image('logo.png', 512, 512)])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Trip.com added.']);

    $channel = OtaChannel::query()->where('code', 'trip_com')->sole();
    $size = getimagesize($channel->getFirstMedia(OtaChannel::LOGO)->getPath('thumb'));

    expect([$size[0], $size[1], $size['mime']])->toBe([128, 128, 'image/webp'])
        ->and(($this->logoEvents)())->toBe(['ota_channel.logo_uploaded']);

    $this->get(route('admin.channels.index'))->assertInertia(fn (Assert $page) => $page
        ->where('channels.0.logoUrl', $channel->logoUrl())
        ->where('channels.0.logoOriginalUrl', $channel->logoOriginalUrl()));
});

test('an edit keeps the logo when none is sent, replaces it, and removes it when asked', function () {
    $channel = ($this->withLogo)(['name' => 'Agoda']);
    $first = $channel->logoUrl();
    $save = fn (array $overrides = []) => $this->actingAs($this->admin)
        ->post(route('admin.channels.update', $channel), ['_method' => 'put', 'name' => 'Agoda', 'remove_logo' => '0', ...$overrides])
        ->assertSessionHasNoErrors();

    $save();
    expect($channel->refresh()->logoUrl())->toBe($first);

    $save(['logo' => UploadedFile::fake()->image('logo.jpg', 300, 300)]);
    expect($channel->refresh()->getMedia(OtaChannel::LOGO))->toHaveCount(1)
        ->and($channel->logoUrl())->not->toBe($first);

    $save(['remove_logo' => '1']);
    expect($channel->refresh()->logoUrl())->toBeNull();

    $save(['remove_logo' => '1']);
    expect(($this->logoEvents)())->toBe(['ota_channel.logo_uploaded', 'ota_channel.logo_removed']);
});

test('the Other channel cannot have a logo', function () {
    $other = OtaChannel::factory()->other()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.channels.update', $other), ['_method' => 'put', 'name' => 'Other', 'logo' => UploadedFile::fake()->image('logo.png', 100, 100)])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'This channel cannot be changed.']);

    expect($other->refresh()->logoUrl())->toBeNull()->and(Activity::query()->count())->toBe(0);
});

test('a file that is not a small PNG or JPEG is refused and no channel is added', function (Closure $file) {
    $this->actingAs($this->admin)
        ->post(route('admin.channels.store'), ['name' => 'Trip.com', 'logo' => $file()])
        ->assertSessionHasErrors('logo');

    expect(OtaChannel::query()->count())->toBe(0);
})->with([
    'an SVG' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
    'over 1 MB' => [fn () => UploadedFile::fake()->image('logo.png', 100, 100)->size(1025)],
    'over 2000 pixels' => [fn () => UploadedFile::fake()->image('logo.png', 2001, 10)],
]);

test('a new channel stays added when its logo cannot be read, and the admin is told', function () {
    Exceptions::fake();

    $this->actingAs($this->admin)
        ->post(route('admin.channels.store'), ['name' => 'Trip.com', 'logo' => ($this->brokenLogo)()])
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Trip.com added, but its logo could not be saved. Edit it to try again.']);

    Exceptions::assertReported(OtaChannelLogoFailedException::class);
    expect(OtaChannel::query()->where('code', 'trip_com')->sole()->getMedia(OtaChannel::LOGO))->toHaveCount(0);
});

test('an edit whose logo cannot be read saves the name and keeps the old logo', function () {
    Exceptions::fake();
    $channel = ($this->withLogo)(['name' => 'Agoda']);
    $before = $channel->logoUrl();

    $this->actingAs($this->admin)
        ->post(route('admin.channels.update', $channel), ['_method' => 'put', 'name' => 'Agoda Partners', 'logo' => ($this->brokenLogo)()])
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Agoda Partners saved, but its logo could not be changed. Edit it to try again.']);

    Exceptions::assertReported(OtaChannelLogoFailedException::class);
    expect($channel->refresh()->name)->toBe('Agoda Partners')
        ->and($channel->getMedia(OtaChannel::LOGO))->toHaveCount(1)
        ->and($channel->logoUrl())->toBe($before)
        ->and(($this->logoEvents)())->toBe([]);
});

test('staff cannot change a channel logo, and an admin needs two-factor when the switch is on', function () {
    config(['estatell.support_require_two_factor' => true]);
    $channel = OtaChannel::factory()->create(['name' => 'Agoda']);
    $payload = fn (): array => ['_method' => 'put', 'name' => 'Agoda', 'logo' => UploadedFile::fake()->image('logo.png', 100, 100)];

    $this->actingAs(User::factory()->create())->post(route('admin.channels.update', $channel), $payload())->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->post(route('admin.channels.update', $channel), $payload())->assertRedirect();

    expect($channel->refresh()->logoUrl())->toBeNull();
});

test('logos add no query per channel', function () {
    ($this->withLogo)();
    ($this->withLogo)();
    Model::preventLazyLoading();

    try {
        DB::enableQueryLog();
        OtaChannel::query()->with('media')->get()->map(OtaChannelData::fromModel(...));
        expect(DB::getQueryLog())->toHaveCount(2);
    } finally {
        Model::preventLazyLoading(false);
    }
});
