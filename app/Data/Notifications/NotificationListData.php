<?php

namespace App\Data\Notifications;

use App\Enums\NotificationInboxTab;
use App\Models\Property;
use App\Models\User;
use App\Services\Notifications\NotificationFeatureOptions;
use App\Services\Notifications\NotificationInbox;
use Illuminate\Notifications\DatabaseNotification;
use Spatie\LaravelData\Data;

/**
 * A page of the in-app notification sheet: 20 rows of one tab, the cursor for the next page, the bell count and, on
 * the first page, the feature filter.
 * See docs/04-notifications/05-in-app-notifications.md#sheet.
 */
class NotificationListData extends Data
{
    public const int PER_PAGE = 20;

    /**
     * @param  list<NotificationItemData>  $items
     */
    public function __construct(
        public array $items,
        public ?string $nextCursor,
        public int $unreadCount,
        public ?NotificationFilterData $filter,
    ) {}

    /**
     * The first page also carries the feature filter; later pages leave it out.
     */
    public static function forUser(User $user, NotificationInbox $inbox, NotificationFeatureOptions $options, NotificationInboxTab $tab, bool $showHidden, ?string $cursor): self
    {
        $page = $inbox->tab($user, $tab, $showHidden)->reorder()->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(self::PER_PAGE, cursor: $cursor);

        /** @var list<DatabaseNotification> $rows */
        $rows = array_values($page->items());
        $codes = array_values(array_unique(array_map(fn (DatabaseNotification $row): string => (string) ($row->data['property_code'] ?? ''), $rows)));
        /** @var array<string, string> $names */
        $names = Property::query()->whereIn('code', $codes)->pluck('name', 'code')->all();

        return new self(
            items: array_map(fn (DatabaseNotification $row): NotificationItemData => NotificationItemData::fromModel($row, $inbox, $names), $rows),
            nextCursor: $page->nextCursor()?->encode(),
            unreadCount: $inbox->unreadCount($user),
            filter: $cursor === null ? NotificationFilterData::forUser($user, $options, $inbox) : null,
        );
    }
}
