import { useHttp, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { count } from '@/routes/account/inbox';
import { NotificationSheet } from './notification-sheet';

/** How often the bell checks for new notifications. Reverb will push instead (commit 6); this stays as the backup. */
const CHECK_EVERY_MS = 60_000;

/**
 * The navbar bell for staff: the unread count (up to "99+"), checked every 60 seconds while the tab is visible, and
 * the notification sheet. See docs/04-notifications/05-in-app-notifications.md#bell.
 */
export function NotificationBell() {
    const { impersonation } = usePage().props;
    const [open, setOpen] = useState(false);
    const [unreadCount, setUnreadCount] = useState(0);
    const [reloadKey, setReloadKey] = useState(0);
    const http = useHttp<Record<string, never>, { unreadCount: number }>({});

    useEffect(() => {
        let current = true;
        let last: number | null = null;

        const check = () => {
            if (document.visibilityState !== 'visible') {
                return;
            }

            http.get(count.url())
                .then((response) => {
                    if (!current) {
                        return;
                    }

                    if (last !== null && response.unreadCount !== last) {
                        setReloadKey((key) => key + 1);
                    }

                    last = response.unreadCount;
                    setUnreadCount(response.unreadCount);
                })
                .catch(() => undefined);
        };

        check();
        const timer = window.setInterval(check, CHECK_EVERY_MS);
        document.addEventListener('visibilitychange', check);

        return () => {
            current = false;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', check);
        };
        // The check runs once on mount and then on a timer.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const label =
        unreadCount > 0
            ? `Notifications, ${unreadCount} unread`
            : 'Notifications';

    return (
        <>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={label}
                className="relative"
                onClick={() => setOpen(true)}
            >
                <Bell />
                {unreadCount > 0 && (
                    <Badge className="pointer-events-none absolute -top-1 -right-1 tabular-nums">
                        {unreadCount > 99 ? '99+' : unreadCount}
                    </Badge>
                )}
            </Button>
            <NotificationSheet
                open={open}
                onOpenChange={setOpen}
                unreadCount={unreadCount}
                onUnreadCount={setUnreadCount}
                reloadKey={reloadKey}
                readOnly={impersonation != null}
            />
        </>
    );
}
