<?php

use App\Actions\Channels\PullChannelRevisions;
use App\Features\ChannelManager;
use App\Jobs\PullChannelRevisionsJob;
use App\Models\ChannelAlert;
use App\Models\ChannelBookingRevision;
use App\Models\Property;
use App\Models\Reservation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ChannelBooking.php';

function fakeChannexFeed(array $revisions, int $feedStatus = 200): void
{
    Http::fake([
        '*/booking_revisions/feed*' => Http::response(
            $feedStatus === 200 ? ['data' => array_map(fn (array $revision): array => ['type' => 'booking_revision', 'id' => $revision['id'], 'attributes' => $revision], $revisions)] : [],
            $feedStatus,
        ),
        '*/booking_revisions/*/ack' => Http::response(['meta' => ['message' => 'Success']], 200),
        '*/availability' => Http::response(['data' => []]),
    ]);
}

test('the feed pull saves each revision oldest first and acknowledges it', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $new = channelRevisionPayload(['id' => 'rev-1']);
    $modified = channelRevisionPayload(['id' => 'rev-2', 'status' => 'modified', 'rooms' => [channelRevisionRoom(['checkin_date' => '2026-10-21', 'checkout_date' => '2026-10-23', 'amount' => '210.00'])]]);
    fakeChannexFeed([$new, $modified]);

    expect(app(PullChannelRevisions::class)($setup['channelProperty']))->toBeNull();

    expect(Reservation::query()->count())->toBe(1)
        ->and(Reservation::query()->sole()->units()->sole()->arrival_date->toDateString())->toBe('2026-10-21')
        ->and(ChannelBookingRevision::query()->whereNotNull('acknowledged_at')->count())->toBe(2)
        ->and(channexAcks())->toHaveCount(2);
    $feed = collect(channexCalls())->first(fn ($request) => str_contains($request->url(), '/booking_revisions/feed'));
    expect($feed->url())->toContain('filter%5Bproperty_id%5D=prop-1');
});

test('a revision already saved is only acknowledged again, never booked twice', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $revision = channelRevisionPayload(['id' => 'rev-1']);
    fakeChannexFeed([$revision]);
    app(PullChannelRevisions::class)($setup['channelProperty']);
    ChannelBookingRevision::query()->update(['acknowledged_at' => null]);

    app(PullChannelRevisions::class)($setup['channelProperty']);

    expect(Reservation::query()->count())->toBe(1)
        ->and(ChannelBookingRevision::query()->count())->toBe(1)
        ->and(ChannelBookingRevision::query()->sole()->acknowledged_at)->not->toBeNull();
});

test('a rate limit stops the pull and returns the wait', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    fakeChannexFeed([], 429);

    expect(app(PullChannelRevisions::class)($setup['channelProperty']))->toBe(60);
});

test('a property with the channel manager off is not pulled', function () {
    $setup = channelBookingSetup();
    fakeChannexFeed([channelRevisionPayload()]);

    expect(app(PullChannelRevisions::class)($setup['channelProperty']))->toBeNull()
        ->and(channexCalls())->toBe([])
        ->and(Reservation::query()->count())->toBe(0);
});

test('a refused revision does not stop the next one', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $bad = channelRevisionPayload(['id' => 'rev-1', 'booking_id' => 'b-bad', 'rooms' => [channelRevisionRoom(['room_type_id' => null])]]);
    $good = channelRevisionPayload(['id' => 'rev-2', 'booking_id' => 'b-good']);
    fakeChannexFeed([$bad, $good]);

    app(PullChannelRevisions::class)($setup['channelProperty']);

    expect(ChannelBookingRevision::query()->where('revision_id', 'rev-1')->sole()->error)->not->toBeNull()
        ->and(ChannelBookingRevision::query()->where('revision_id', 'rev-2')->sole()->acknowledged_at)->not->toBeNull()
        ->and(Reservation::query()->count())->toBe(1);
});

test('every page of the feed is read, so revisions that cannot be saved do not hide newer ones', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $bad = channelRevisionPayload(['booking_id' => 'b-bad', 'rooms' => []]);
    $first = array_map(fn (int $number): array => [...$bad, 'id' => "bad-{$number}"], range(1, 100));
    $page = fn (array $revisions) => Http::response(['data' => array_map(fn (array $revision): array => ['id' => $revision['id'], 'attributes' => $revision], $revisions)]);
    Http::fake([
        '*/booking_revisions/feed*' => Http::sequence([$page($first), $page([channelRevisionPayload(['id' => 'rev-good'])])]),
        '*/ack' => Http::response([]),
        '*/availability' => Http::response(['data' => []]),
    ]);

    app(PullChannelRevisions::class)($setup['channelProperty']);

    expect(Reservation::query()->count())->toBe(1)
        ->and(ChannelBookingRevision::query()->where('revision_id', 'rev-good')->sole()->acknowledged_at)->not->toBeNull();
    $pages = collect(channexCalls())->filter(fn ($request) => str_contains($request->url(), '/feed'))->map(fn ($request) => $request->data()['pagination']['page'] ?? null)->values()->all();
    expect($pages)->toBe([1, 2]);
});

test('a revision that fails unexpectedly keeps an error and does not stop the next one', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $bad = channelRevisionPayload(['id' => 'rev-1', 'booking_id' => 'b-bad', 'rooms' => [channelRevisionRoom(['checkin_date' => 'not a date'])]]);
    fakeChannexFeed([$bad, channelRevisionPayload(['id' => 'rev-2', 'booking_id' => 'b-good'])]);

    app(PullChannelRevisions::class)($setup['channelProperty']);

    $failed = ChannelBookingRevision::query()->where('revision_id', 'rev-1')->sole();
    expect($failed->error)->toContain('could not save')
        ->and($failed->acknowledged_at)->toBeNull()
        ->and(ChannelBookingRevision::query()->where('revision_id', 'rev-2')->sole()->acknowledged_at)->not->toBeNull();
});

test('a revision of an unknown kind opens one alert', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    fakeChannexFeed([channelRevisionPayload(['id' => 'rev-1', 'status' => 'no_show'])]);

    app(PullChannelRevisions::class)($setup['channelProperty']);
    app(PullChannelRevisions::class)($setup['channelProperty']);

    expect(ChannelAlert::query()->sole()->revision_id)->toBe('rev-1')
        ->and(channexAcks())->toBe([]);
});

test('a refused feed keeps the reason on the property', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    fakeChannexFeed([], 401);

    expect(app(PullChannelRevisions::class)($setup['channelProperty']))->toBe(300)
        ->and($setup['channelProperty']->refresh()->last_error)->toContain('401');
});

test('a failed change never overwrites a newer one that was saved', function () {
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $new = channelRevisionPayload(['id' => 'rev-1']);
    $old = channelRevisionPayload(['id' => 'rev-2', 'status' => 'modified', 'currency' => 'USD', 'rooms' => [channelRevisionRoom(['checkin_date' => '2026-10-21', 'checkout_date' => '2026-10-23'])]]);
    $newest = channelRevisionPayload(['id' => 'rev-3', 'status' => 'modified', 'rooms' => [channelRevisionRoom(['checkin_date' => '2026-10-22', 'checkout_date' => '2026-10-24'])]]);
    fakeChannexFeed([$new, $old, $newest]);
    app(PullChannelRevisions::class)($setup['channelProperty']);
    $failed = ChannelBookingRevision::query()->where('revision_id', 'rev-2')->sole();
    expect($failed->error)->not->toBeNull();
    $failed->update(['payload' => [...$failed->payload, 'currency' => 'MYR']]);

    app(PullChannelRevisions::class)($setup['channelProperty']);

    expect(Reservation::query()->sole()->units()->sole()->arrival_date->toDateString())->toBe('2026-10-22')
        ->and($failed->refresh()->acknowledged_at)->not->toBeNull()
        ->and($failed->error)->toBeNull();
});

test('the scheduled pull reads the account feed once and queues only the properties in it', function () {
    Queue::fake();
    $setup = channelBookingSetup();
    channelSyncedProperty(Property::factory()->create(), 'prop-2');
    fakeChannexFeed([channelRevisionPayload(['id' => 'rev-1']), channelRevisionPayload(['id' => 'rev-2']), channelRevisionPayload(['id' => 'rev-3', 'property_id' => 'not-ours'])]);

    $this->artisan('channels:pull-revisions')->assertSuccessful();

    Queue::assertPushed(PullChannelRevisionsJob::class, 1);
    Queue::assertPushed(PullChannelRevisionsJob::class, fn (PullChannelRevisionsJob $job): bool => $job->channelPropertyId === $setup['channelProperty']->id);
    expect(channexCalls())->toHaveCount(1)
        ->and(channexCalls()[0]->url())->not->toContain('property_id');
});

test('a pull that meets a running one waits for it instead of failing', function () {
    config(['queue.default' => 'database']);
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    fakeChannexFeed([channelRevisionPayload(['id' => 'rev-1'])]);
    PullChannelRevisionsJob::dispatch($setup['channelProperty']->id);
    $job = new PullChannelRevisionsJob($setup['channelProperty']->id);
    $lock = Cache::lock($job->middleware()[0]->getLockKey($job), 600);
    $lock->get();

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true]);
    expect(Reservation::query()->count())->toBe(0);
    $lock->release();
    $this->travel(31)->seconds();
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true]);

    expect(Reservation::query()->count())->toBe(1);
});
