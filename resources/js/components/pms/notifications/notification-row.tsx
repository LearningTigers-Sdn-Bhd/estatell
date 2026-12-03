import { formatDistanceToNow } from 'date-fns';
import {
    Archive,
    ArchiveRestore,
    Eye,
    Mail,
    MailOpen,
    MoreHorizontal,
} from 'lucide-react';
import { NotificationIcon } from '@/components/pms/notification-icon';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

type Item = App.Data.Notifications.NotificationItemData;

/** The icon colour for a row: red when something failed, amber when it needs a check, grey otherwise. */
export function toneClass(tone: string): string {
    if (tone === 'danger') {
        return 'text-destructive';
    }

    if (tone === 'warning') {
        return 'text-warning';
    }

    return 'text-muted-foreground';
}

/** "5 minutes ago". */
export function timeAgo(item: Item): string {
    return formatDistanceToNow(new Date(item.createdAt), { addSuffix: true });
}

/** "Channel manager · Harimau · 5 minutes ago". */
export function rowMeta(item: Item): string {
    return [item.featureLabel, item.propertyName, timeAgo(item)]
        .filter(Boolean)
        .join(' · ');
}

/**
 * One row of the notification sheet: type icon, title, body, then feature, property and time. Unread rows show a dot
 * and a bold title. A click opens the details; the ⋯ menu marks it read or unread and archives or restores it.
 */
export function NotificationRow({
    item,
    readOnly,
    onOpen,
    onToggleRead,
    onToggleArchive,
}: {
    item: Item;
    readOnly: boolean;
    onOpen: () => void;
    onToggleRead: () => void;
    onToggleArchive: () => void;
}) {
    return (
        <li
            data-notification-row
            className="flex items-start gap-3 border-b px-4 py-3"
        >
            <button
                type="button"
                onClick={onOpen}
                className="flex min-w-0 flex-1 items-start gap-3 rounded-md text-left outline-hidden focus-visible:ring-2 focus-visible:ring-ring"
            >
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted">
                    <NotificationIcon
                        name={item.icon}
                        className={cn('size-4', toneClass(item.tone))}
                    />
                </span>
                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="flex items-center gap-2">
                        {!item.read && (
                            <span
                                aria-label="Unread"
                                className="size-2 shrink-0 rounded-full bg-primary"
                            />
                        )}
                        <span
                            className={cn(
                                'truncate',
                                !item.read && 'font-semibold',
                            )}
                        >
                            {item.title}
                        </span>
                    </span>
                    {item.body && (
                        <span className="line-clamp-2 text-muted-foreground">
                            {item.body}
                        </span>
                    )}
                    <span className="truncate text-xs text-muted-foreground tabular-nums">
                        {rowMeta(item)}
                    </span>
                </span>
            </button>
            <DropdownMenu>
                <DropdownMenuTrigger
                    render={
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            aria-label={`Actions for ${item.title}`}
                        />
                    }
                >
                    <MoreHorizontal />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem onClick={onOpen}>
                        <Eye />
                        View details
                    </DropdownMenuItem>
                    {!readOnly && (
                        <>
                            <DropdownMenuItem onClick={onToggleRead}>
                                {item.read ? <Mail /> : <MailOpen />}
                                {item.read ? 'Mark as unread' : 'Mark as read'}
                            </DropdownMenuItem>
                            <DropdownMenuItem onClick={onToggleArchive}>
                                {item.archived ? (
                                    <ArchiveRestore />
                                ) : (
                                    <Archive />
                                )}
                                {item.archived ? 'Restore' : 'Archive'}
                            </DropdownMenuItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </li>
    );
}
