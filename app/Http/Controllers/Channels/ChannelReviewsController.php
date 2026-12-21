<?php

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\ReplyToChannelReview;
use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\ChannelReplyRequest;
use App\Models\Property;
use App\Services\Channels\Reviews\ChannelReviewList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Reviews tab of the hotel's Channel Manager: Booking.com and Expedia reviews, their scores, and the hotel's
 * reply. Behind `channels` and `channel.view`; replying needs `channel.reply`. See docs/21-channels/11-reviews.md.
 */
class ChannelReviewsController extends Controller
{
    public function index(Request $request, Property $property, ChannelReviewList $list): Response
    {
        $user = $request->user();
        $unanswered = $request->string('status')->toString() === 'unanswered';

        return Inertia::render('channel-manager/reviews', [
            'status' => $unanswered ? 'unanswered' : 'all',
            'reviews' => $list->paginate($property, $unanswered, $user->can(PermissionEnum::ChannelReply->value), $user->can(PermissionEnum::ReservationsView->value)),
            'summary' => $list->summary($property),
        ]);
    }

    public function reply(ChannelReplyRequest $request, Property $property, int $review, ChannelReviewList $list, ReplyToChannelReview $reply): RedirectResponse
    {
        $found = $list->find($property, $review);
        abort_if($found === null, 404);

        $result = $reply($request->user(), $found, $request->validated('body'));
        Inertia::flash('toast', ['type' => $result->ok ? 'success' : 'error', 'message' => $result->message]);

        return back();
    }
}
