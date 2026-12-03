import { useHttp } from '@inertiajs/react';
import { BellOff, CircleAlert, Settings, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Empty,
    EmptyContent,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
} from '@/components/ui/empty';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { toast } from '@/components/ui/toast';
import {
    archive,
    features,
    index,
    read,
    readAll,
    restore,
    unread,
} from '@/routes/account/inbox';
import { edit as notificationSettings } from '@/routes/account/notifications';
import { NotificationDetailsDialog } from './notification-details-dialog';
import { NotificationFeatureFilter } from './notification-feature-filter';
import { NotificationRow } from './notification-row';

type Item = App.Data.Notifications.NotificationItemData;
type List = App.Data.Notifications.NotificationListData;
type Tab = App.Enums.NotificationInboxTab;
type Filter = App.Data.Notifications.NotificationFilterData;
type Feature = App.Enums.NotificationFeature;
type CountResponse = { unreadCount: number };

const tabs: { value: Tab; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'unread', label: 'Unread' },
    { value: 'archived', label: 'Archived' },
];

type State =
    | { status: 'loading' }
    | { status: 'failed' }
    | { status: 'ready'; items: Item[]; nextCursor: string | null };

/**
 * The notification sheet: All, Unread and Archived tabs, 20 rows at a time with more on scroll, a ⋯ menu per row and
 * a details Dialog. During support "view as" it only reads. See docs/04-notifications/05-in-app-notifications.md#sheet.
 */
export function NotificationSheet({
    open,
    onOpenChange,
    unreadCount,
    onUnreadCount,
    reloadKey,
    readOnly,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    unreadCount: number;
    onUnreadCount: (count: number) => void;
    /** Changes when the 60-second check finds a new count, so an open list reloads. */
    reloadKey: number;
    readOnly: boolean;
}) {
    const [tab, setTab] = useState<Tab>('all');
    const [state, setState] = useState<State>({ status: 'loading' });
    const [loadingMore, setLoadingMore] = useState(false);
    const [details, setDetails] = useState<Item | null>(null);
    const [attempt, setAttempt] = useState(0);
    const [filter, setFilter] = useState<Filter | null>(null);
    const [showHidden, setShowHidden] = useState(false);
    const listHttp = useHttp<Record<string, never>, List>({});
    const writeHttp = useHttp<Record<string, never>, CountResponse>({});
    const readAllHttp = useHttp<
        { tab: Tab; show_hidden: boolean },
        CountResponse
    >({ tab: 'all', show_hidden: false });
    const filterHttp = useHttp<{ hidden: Feature[] }, CountResponse>({
        hidden: [],
    });

    // "Show all" lasts until the sheet closes.
    useEffect(() => {
        if (!open) {
            setShowHidden(false);
        }
    }, [open]);
    const sentinel = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        let current = true;

        setState((previous) =>
            previous.status === 'ready' ? previous : { status: 'loading' },
        );
        listHttp
            .get(
                index.url({
                    query: { tab, show_hidden: showHidden ? 1 : 0 },
                }),
            )
            .then((list) => {
                if (current) {
                    setFilter(list.filter);
                    setState({
                        status: 'ready',
                        items: list.items,
                        nextCursor: list.nextCursor,
                    });
                    onUnreadCount(list.unreadCount);
                }
            })
            .catch(() => current && setState({ status: 'failed' }));

        return () => {
            current = false;
        };
        // The list depends only on these; the http helper and the callback are stable enough.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, tab, showHidden, reloadKey, attempt]);

    const nextCursor = state.status === 'ready' ? state.nextCursor : null;

    const loadMore = useCallback(() => {
        if (nextCursor === null || loadingMore) {
            return;
        }

        setLoadingMore(true);
        listHttp
            .get(
                index.url({
                    query: {
                        tab,
                        cursor: nextCursor,
                        show_hidden: showHidden ? 1 : 0,
                    },
                }),
            )
            .then((list) =>
                setState((previous) =>
                    previous.status === 'ready'
                        ? {
                              status: 'ready',
                              items: [...previous.items, ...list.items],
                              nextCursor: list.nextCursor,
                          }
                        : previous,
                ),
            )
            .catch(() =>
                toast.add({
                    title: 'More notifications could not be loaded.',
                    type: 'error',
                }),
            )
            .finally(() => setLoadingMore(false));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [nextCursor, loadingMore, tab, showHidden]);

    useEffect(() => {
        const target = sentinel.current;

        if (target === null || nextCursor === null) {
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                loadMore();
            }
        });
        observer.observe(target);

        return () => observer.disconnect();
    }, [nextCursor, loadMore]);

    const update = (id: string, change: (item: Item) => Item | null) =>
        setState((previous) =>
            previous.status === 'ready'
                ? {
                      ...previous,
                      items: previous.items.flatMap((item) => {
                          if (item.id !== id) {
                              return [item];
                          }

                          const next = change(item);

                          return next === null ? [] : [next];
                      }),
                  }
                : previous,
        );

    const send = (request: Promise<CountResponse>) =>
        request
            .then((response) => onUnreadCount(response.unreadCount))
            .catch(() => {
                toast.add({
                    title: 'The notification could not be updated.',
                    type: 'error',
                });
                setAttempt((count) => count + 1);
            });

    const markRead = (item: Item) => {
        update(item.id, (row) => ({ ...row, read: true }));
        void send(writeHttp.post(read.url(item.id)));
    };

    const toggleRead = (item: Item) => {
        if (!item.read) {
            markRead(item);

            return;
        }

        update(item.id, (row) => ({ ...row, read: false }));
        void send(writeHttp.delete(unread.url(item.id)));
    };

    const toggleArchive = (item: Item) => {
        update(item.id, () => null);
        void send(
            item.archived
                ? writeHttp.delete(restore.url(item.id))
                : writeHttp.post(archive.url(item.id)),
        );
    };

    const openDetails = (item: Item) => {
        if (!item.read && !readOnly) {
            markRead(item);
        }

        setDetails({ ...item, read: true });
    };

    const markAllRead = () => {
        readAllHttp.transform(() => ({ tab, show_hidden: showHidden }));
        void send(readAllHttp.post(readAll.url())).then(() =>
            setAttempt((count) => count + 1),
        );
    };

    const changeHidden = (hidden: Feature[]) => {
        setFilter((previous) =>
            previous === null
                ? previous
                : {
                      ...previous,
                      features: previous.features.map((feature) => ({
                          ...feature,
                          hidden: hidden.includes(feature.value),
                      })),
                  },
        );
        filterHttp.transform(() => ({ hidden }));
        void send(filterHttp.put(features.url())).then(() =>
            setAttempt((count) => count + 1),
        );
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                showCloseButton={false}
                className="gap-0 data-[side=right]:w-full data-[side=right]:sm:max-w-none data-[side=right]:md:max-w-120"
            >
                <SheetHeader className="gap-3 border-b pb-0">
                    <div className="flex items-center justify-between gap-2">
                        <SheetTitle>Notifications</SheetTitle>
                        <div className="flex items-center gap-1">
                            <a
                                href={notificationSettings.url()}
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label="Notification settings"
                                className={buttonVariants({
                                    variant: 'ghost',
                                    size: 'icon-sm',
                                })}
                            >
                                <Settings />
                            </a>
                            <SheetClose
                                render={
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label="Close"
                                    />
                                }
                            >
                                <X />
                            </SheetClose>
                        </div>
                    </div>
                    <SheetDescription className="sr-only">
                        Notifications from every property you can open.
                    </SheetDescription>
                    <div className="flex items-end justify-between gap-2">
                        <Tabs
                            value={tab}
                            onValueChange={(value) => setTab(value as Tab)}
                        >
                            <TabsList variant="line">
                                {tabs.map((option) => (
                                    <TabsTrigger
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                        {option.value === 'unread' &&
                                            unreadCount > 0 && (
                                                <span className="text-muted-foreground tabular-nums">
                                                    {unreadCount > 99
                                                        ? '99+'
                                                        : unreadCount}
                                                </span>
                                            )}
                                    </TabsTrigger>
                                ))}
                            </TabsList>
                        </Tabs>
                        {!readOnly && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="mb-1"
                                disabled={
                                    state.status !== 'ready' ||
                                    readAllHttp.processing ||
                                    (tab === 'archived'
                                        ? !state.items.some(
                                              (item) => !item.read,
                                          )
                                        : unreadCount === 0)
                                }
                                onClick={markAllRead}
                            >
                                Mark all read
                            </Button>
                        )}
                    </div>
                </SheetHeader>
                {filter !== null && filter.features.length > 1 && (
                    <NotificationFeatureFilter
                        features={filter.features}
                        readOnly={readOnly}
                        onHiddenChange={changeHidden}
                    />
                )}
                <div className="flex flex-1 flex-col overflow-y-auto">
                    {state.status === 'loading' && (
                        <div aria-busy="true" className="flex flex-col">
                            {[0, 1, 2, 3].map((row) => (
                                <div
                                    key={row}
                                    className="flex gap-3 border-b px-4 py-3"
                                >
                                    <Skeleton className="size-8 rounded-lg" />
                                    <div className="flex flex-1 flex-col gap-2">
                                        <Skeleton className="h-4 w-3/4" />
                                        <Skeleton className="h-3 w-1/2" />
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                    {state.status === 'failed' && (
                        <Empty>
                            <EmptyHeader>
                                <EmptyMedia variant="icon">
                                    <CircleAlert />
                                </EmptyMedia>
                                <EmptyTitle>
                                    Notifications could not load
                                </EmptyTitle>
                                <EmptyDescription>
                                    Check your connection, then try again.
                                </EmptyDescription>
                            </EmptyHeader>
                            <EmptyContent>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setAttempt((count) => count + 1)
                                    }
                                >
                                    Try again
                                </Button>
                            </EmptyContent>
                        </Empty>
                    )}
                    {state.status === 'ready' && state.items.length === 0 && (
                        <Empty>
                            <EmptyHeader>
                                <EmptyMedia variant="icon">
                                    <BellOff />
                                </EmptyMedia>
                                <EmptyTitle>
                                    {tab === 'archived'
                                        ? 'No archived notifications'
                                        : tab === 'unread'
                                          ? 'All caught up'
                                          : 'No notifications yet'}
                                </EmptyTitle>
                                <EmptyDescription>
                                    {tab === 'archived'
                                        ? 'Notifications you archive show here.'
                                        : 'New bookings, audits and alerts show here.'}
                                </EmptyDescription>
                            </EmptyHeader>
                        </Empty>
                    )}
                    {state.status === 'ready' && state.items.length > 0 && (
                        <ul className="flex flex-col">
                            {state.items.map((item) => (
                                <NotificationRow
                                    key={item.id}
                                    item={item}
                                    readOnly={readOnly}
                                    onOpen={() => openDetails(item)}
                                    onToggleRead={() => toggleRead(item)}
                                    onToggleArchive={() => toggleArchive(item)}
                                />
                            ))}
                        </ul>
                    )}
                    {!showHidden &&
                        filter !== null &&
                        filter.hiddenUnreadCount > 0 &&
                        nextCursor === null &&
                        state.status === 'ready' && (
                            <div className="flex items-center justify-between gap-2 border-b px-4 py-3 text-muted-foreground">
                                <span className="tabular-nums">
                                    {filter.hiddenUnreadCount} unread in hidden
                                    features
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setShowHidden(true)}
                                >
                                    Show all
                                </Button>
                            </div>
                        )}
                    {nextCursor !== null && (
                        <div ref={sentinel} className="flex justify-center p-4">
                            {loadingMore && <Spinner />}
                        </div>
                    )}
                </div>
                <NotificationDetailsDialog
                    item={details}
                    onClose={() => setDetails(null)}
                />
            </SheetContent>
        </Sheet>
    );
}
