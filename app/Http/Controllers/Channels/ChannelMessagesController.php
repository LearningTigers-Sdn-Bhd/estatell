<?php

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\SendChannelMessage;
use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\ChannelReplyRequest;
use App\Models\Property;
use App\Services\Channels\Messages\ChannelMessageList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The OTA messages tab of the Chat handovers inbox: Booking.com and Expedia guest chats, and staff replies. Behind
 * `channels` and `front-desk.view`; replying needs `channel.reply`. See docs/21-channels/10-guest-messages.md.
 */
class ChannelMessagesController extends Controller
{
    public function index(Request $request, Property $property, ChannelMessageList $list): Response
    {
        $user = $request->user();
        $waiting = $request->string('status')->toString() !== 'all';
        $withLinks = $user->can(PermissionEnum::ReservationsView->value);
        $threadId = $request->integer('thread');
        $thread = $threadId > 0 ? $list->find($property, $threadId) : null;

        return Inertia::render('ai-chats/ota', [
            'status' => $waiting ? 'waiting' : 'all',
            'threads' => $list->paginate($property, $waiting, $withLinks),
            'waitingCount' => $list->waitingCount($property),
            'selectedThread' => $thread === null ? null : $list->show($thread, $withLinks, $user->can(PermissionEnum::ChannelReply->value)),
        ]);
    }

    public function reply(ChannelReplyRequest $request, Property $property, int $thread, ChannelMessageList $list, SendChannelMessage $send): RedirectResponse
    {
        $found = $list->find($property, $thread);
        abort_if($found === null, 404);

        $result = $send($request->user(), $found, $request->validated('body'));
        Inertia::flash('toast', ['type' => $result->ok ? 'success' : 'error', 'message' => $result->message]);

        return back();
    }
}
