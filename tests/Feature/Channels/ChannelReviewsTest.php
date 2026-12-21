<?php

use App\Actions\Channels\SyncChannelReviews;
use App\Enums\PermissionEnum;
use App\Features\ChannelManager;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelProperty;
use App\Models\ChannelReview;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ChannelBooking.php';

/** The channel booking setup with the Channel Manager on, and a manager who may reply. */
function otaReviewsSetup(): array
{
    $setup = channelBookingSetup();
    Feature::for($setup['property'])->activate(ChannelManager::class);
    $staff = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ChannelView, PermissionEnum::ChannelReply])->create();

    return [...$setup, 'staff' => $staff];
}

/**
 * A review as the channel manager lists it (the shape staging returned on 2026-12-18).
 *
 * @return array<string, mixed>
 */
function otaReview(string $id, array $attributes = [], string $property = 'prop-1'): array
{
    return [
        'id' => $id,
        'type' => 'review',
        'attributes' => [
            'content' => 'Headline: Great.\r\n\r\nPositive: Friendly staff.',
            'guest_name' => null,
            'ota' => 'BookingCom',
            'ota_reservation_id' => '9996013801',
            'overall_score' => 9.0,
            'reply' => null,
            'reply_error' => null,
            'is_replied' => false,
            'received_at' => '2026-10-12T08:54:26.000000',
            'expired_at' => '2027-01-10T08:54:26.000000',
            'scores' => [['category' => 'clean', 'score' => 8.0], ['category' => 'staff', 'score' => 10.0]],
            ...$attributes,
        ],
        'relationships' => ['property' => ['data' => ['id' => $property, 'type' => 'property']], 'channel' => ['data' => ['id' => 'channel-1', 'type' => 'channel']]],
    ];
}

/**
 * Answer the reviews list with `$reviews`, read at each call, so a test can change it between polls.
 *
 * @param  list<array<string, mixed>>  $reviews
 */
function fakeOtaReviews(array &$reviews, int $replyStatus = 200): void
{
    Http::fake(function (Request $request) use (&$reviews, $replyStatus) {
        if (preg_match('#/reviews/([^/?]+)/reply$#', $request->url(), $match) === 1) {
            return $replyStatus === 200
                ? Http::response(['data' => ['id' => $match[1], 'type' => 'review', 'attributes' => ['is_replied' => true, 'reply' => $request->data()['reply']['reply']]]])
                : Http::response(['errors' => ['code' => 'validation_error']], $replyStatus);
        }

        return Http::response(['data' => $reviews, 'meta' => ['page' => 1, 'limit' => 100, 'total' => count($reviews)]]);
    });
}

test('the poll saves Booking.com reviews on the reservation, skips Airbnb, and keeps a later reply', function () {
    $setup = otaReviewsSetup();
    $reservation = Reservation::factory()->for($setup['property'])->create();
    ChannelBookingRevision::factory()->for($setup['channelProperty'])->create(['payload' => ['ota_reservation_code' => '9996013801'], 'reservation_id' => $reservation->id]);
    $reviews = [otaReview('review-1'), otaReview('review-air', ['ota' => 'AirBNB']), otaReview('review-other', property: 'someone-else')];
    fakeOtaReviews($reviews);

    expect(app(SyncChannelReviews::class)())->toBe(1);

    $review = ChannelReview::query()->sole();
    expect($review->reservation_id)->toBe($reservation->id)
        ->and($review->overall_score)->toBe('9.0')
        ->and($review->expires_at->toDateString())->toBe('2027-01-10')
        ->and($review->reply)->toBeNull();

    $reviews = [otaReview('review-1', ['reply' => 'Thank you!', 'is_replied' => true])];
    app(SyncChannelReviews::class)();

    expect(ChannelReview::query()->sole()->reply)->toBe('Thank you!')
        ->and(ChannelReview::query()->sole()->replied_at)->not->toBeNull();
});

test('the Reviews tab shows the average scores and lists the reviews that wait for a reply', function () {
    $setup = otaReviewsSetup();
    ChannelReview::factory()->for($setup['channelProperty'])->create(['overall_score' => '8.0', 'payload' => ['scores' => [['category' => 'clean', 'score' => 7.0]]]]);
    ChannelReview::factory()->for($setup['channelProperty'])->create(['overall_score' => '10.0', 'reply' => 'Thanks', 'payload' => ['scores' => [['category' => 'clean', 'score' => 9.0]]]]);
    ChannelReview::factory()->for($setup['channelProperty'])->create(['overall_score' => '6.0', 'expires_at' => now()->subDay(), 'payload' => []]);
    ChannelReview::factory()->for(ChannelProperty::factory()->for(Property::factory()))->create(['overall_score' => '1.0']);

    $this->actingAs($setup['staff'])->get(route('channel-manager.reviews', $setup['property']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('channel-manager/reviews')
            ->where('summary.count', 3)
            ->where('summary.average', '8.0')
            ->where('summary.unanswered', 1)
            ->where('summary.categories', [['category' => 'clean', 'label' => 'Cleanliness', 'score' => '8.0']])
            ->has('reviews.data', 3));

    $this->actingAs($setup['staff'])->get(route('channel-manager.reviews', [$setup['property'], 'status' => 'unanswered']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('reviews.data', 1)
            ->where('reviews.data.0.overallScore', '8.0')
            ->where('reviews.data.0.canReply', true)
            ->where('reviews.data.0.scores.0.label', 'Cleanliness'));
});

test('a reply goes to the OTA and is kept with the staff member', function () {
    $setup = otaReviewsSetup();
    $review = ChannelReview::factory()->for($setup['channelProperty'])->create(['external_review_id' => 'review-1']);
    $none = [];
    fakeOtaReviews($none);

    $this->actingAs($setup['staff'])->post(route('channel-manager.reviews.reply', [$setup['property'], $review]), ['body' => 'Thank you for staying with us.'])
        ->assertInertiaFlash('toast.type', 'success');

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/reviews/review-1/reply') && $request->data() === ['reply' => ['reply' => 'Thank you for staying with us.']]);
    expect($review->fresh()->reply)->toBe('Thank you for staying with us.')
        ->and($review->fresh()->replied_by_user_id)->toBe($setup['staff']->id);
});

test('a review with a reply or past its window is refused without a call, and replying needs channel.reply on the own property', function () {
    $setup = otaReviewsSetup();
    $replied = ChannelReview::factory()->for($setup['channelProperty'])->create(['reply' => 'Thanks']);
    $expired = ChannelReview::factory()->for($setup['channelProperty'])->create(['expires_at' => now()->subDay()]);
    $none = [];
    fakeOtaReviews($none);

    foreach ([$replied, $expired] as $review) {
        $this->actingAs($setup['staff'])->post(route('channel-manager.reviews.reply', [$setup['property'], $review]), ['body' => 'Hello'])
            ->assertInertiaFlash('toast.type', 'error');
    }
    Http::assertNothingSent();

    $open = ChannelReview::factory()->for($setup['channelProperty'])->create();
    $reader = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ChannelView])->create();
    $this->actingAs($reader)->post(route('channel-manager.reviews.reply', [$setup['property'], $open]), ['body' => 'Hello'])->assertForbidden();

    $other = ChannelReview::factory()->for(ChannelProperty::factory()->for(Property::factory()))->create();
    $this->actingAs($setup['staff'])->post(route('channel-manager.reviews.reply', [$setup['property'], $other]), ['body' => 'Hello'])->assertNotFound();
});

test('a reply the OTA refuses is not kept', function () {
    $setup = otaReviewsSetup();
    $review = ChannelReview::factory()->for($setup['channelProperty'])->create();
    $none = [];
    fakeOtaReviews($none, replyStatus: 422);

    $this->actingAs($setup['staff'])->post(route('channel-manager.reviews.reply', [$setup['property'], $review]), ['body' => 'Hello'])
        ->assertInertiaFlash('toast.type', 'error');

    expect($review->fresh()->reply)->toBeNull();
});
