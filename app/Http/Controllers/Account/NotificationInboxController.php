<?php

namespace App\Http\Controllers\Account;

use App\Actions\Notifications\ArchiveNotification;
use App\Actions\Notifications\MarkAllNotificationsRead;
use App\Actions\Notifications\MarkNotificationRead;
use App\Actions\Notifications\MarkNotificationUnread;
use App\Actions\Notifications\RestoreNotification;
use App\Actions\Notifications\UpdateHiddenNotificationFeatures;
use App\Data\Notifications\NotificationListData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\NotificationInboxRequest;
use App\Http\Requests\Notifications\UpdateHiddenNotificationFeaturesRequest;
use App\Models\User;
use App\Services\Notifications\NotificationFeatureOptions;
use App\Services\Notifications\NotificationInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The JSON endpoints of the in-app notification bell and sheet, for staff. Each write answers with the new bell count.
 * During support "view as" only the reads are open. See docs/04-notifications/05-in-app-notifications.md.
 */
class NotificationInboxController extends Controller
{
    public function __construct(private NotificationInbox $inbox) {}

    public function index(NotificationInboxRequest $request, NotificationFeatureOptions $options): JsonResponse
    {
        return response()->json(NotificationListData::forUser($this->staff($request), $this->inbox, $options, $request->tab(), $request->showHidden(), $request->cursor()));
    }

    public function count(Request $request): JsonResponse
    {
        return $this->unreadCount($this->staff($request));
    }

    public function read(Request $request, string $notification, MarkNotificationRead $markRead): JsonResponse
    {
        $markRead($this->row($request, $notification));

        return $this->unreadCount($request->user());
    }

    public function unread(Request $request, string $notification, MarkNotificationUnread $markUnread): JsonResponse
    {
        $markUnread($this->row($request, $notification));

        return $this->unreadCount($request->user());
    }

    public function archive(Request $request, string $notification, ArchiveNotification $archive): JsonResponse
    {
        $archive($this->row($request, $notification));

        return $this->unreadCount($request->user());
    }

    public function restore(Request $request, string $notification, RestoreNotification $restore): JsonResponse
    {
        $restore($this->row($request, $notification));

        return $this->unreadCount($request->user());
    }

    public function readAll(NotificationInboxRequest $request, MarkAllNotificationsRead $markAllRead): JsonResponse
    {
        $user = $this->staff($request);
        $markAllRead($user, $request->tab(), $request->showHidden());

        return $this->unreadCount($user);
    }

    public function features(UpdateHiddenNotificationFeaturesRequest $request, UpdateHiddenNotificationFeatures $updateHidden): JsonResponse
    {
        $user = $this->staff($request);

        if (! $updateHidden($user, $request->hidden())) {
            return response()->json(['message' => __('Keep at least one feature.')], 422);
        }

        return $this->unreadCount($user);
    }

    /**
     * The signed-in staff user. Admins and users without a property have no bell.
     */
    private function staff(Request $request): User
    {
        $user = $request->user();

        abort_if($user->is_admin || $user->property_id === null, 404);

        return $user;
    }

    private function row(Request $request, string $id): DatabaseNotification
    {
        $notification = $this->inbox->find($this->staff($request), $id);

        abort_if($notification === null, 404);

        return $notification;
    }

    private function unreadCount(User $user): JsonResponse
    {
        return response()->json(['unreadCount' => $this->inbox->unreadCount($user)]);
    }
}
