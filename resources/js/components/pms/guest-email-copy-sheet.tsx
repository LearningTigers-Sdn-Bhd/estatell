import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { EmailPreview } from '@/components/pms/email-preview';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { formatBusinessDay } from '@/lib/business-date';
import { show as showReservation } from '@/routes/reservations';

type Copy = App.Data.Notifications.GuestEmailCopyData;

/**
 * `sentAt` comes in the property time zone (`2026-10-14T20:00:00+08:00`). Reading the parts from the string keeps the
 * text the same on the server and in a browser set to another time zone.
 */
export function formatSentAt(sentAt: string): string {
    return `${formatBusinessDay(sentAt.slice(0, 10), 'short')} ${sentAt.slice(11, 16)}`;
}

/**
 * One guest email as the guest got it: who it went to, its status and the rendered email. The page reads it through
 * the optional prop `prop` with `?copy=` the email's id when the Sheet opens. A door PIN shows as dots.
 * See docs/38-guest-emails/04-sent-emails.md.
 */
export function GuestEmailCopySheet({
    copyId,
    prop,
    showBooking = false,
    onClose,
}: {
    copyId: number | null;
    prop: 'copy' | 'guestEmailCopy';
    /** Links to the booking, for the Log page. */
    showBooking?: boolean;
    onClose: () => void;
}) {
    const [loaded, setLoaded] = useState<Copy | null>(null);

    useEffect(() => {
        if (copyId === null) {
            return;
        }

        router.reload({
            only: [prop],
            data: { copy: copyId },
            preserveUrl: true,
            onSuccess: (page) =>
                setLoaded((page.props[prop] as Copy | null) ?? null),
        });
    }, [copyId, prop]);

    const copy = loaded !== null && loaded.id === copyId ? loaded : null;

    return (
        <Sheet
            open={copyId !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <SheetContent className="data-[side=right]:sm:max-w-3xl">
                <SheetHeader>
                    <SheetTitle>{copy?.email ?? 'Sent email'}</SheetTitle>
                    <SheetDescription>
                        {copy
                            ? `Sent ${formatSentAt(copy.sentAt)}, as the guest got it.`
                            : 'Loading the email…'}
                    </SheetDescription>
                </SheetHeader>
                <div className="flex flex-col gap-4 overflow-y-auto px-4 pb-4">
                    {copy ? (
                        <>
                            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                                <dt className="text-muted-foreground">
                                    Status
                                </dt>
                                <dd className="flex flex-wrap items-center gap-2">
                                    <StatusBadge status={copy.status} />
                                    {copy.reason && (
                                        <span className="text-muted-foreground">
                                            {copy.reason}
                                        </span>
                                    )}
                                </dd>
                                <dt className="text-muted-foreground">From</dt>
                                <dd className="min-w-0 break-words">
                                    {copy.from}
                                </dd>
                                <dt className="text-muted-foreground">To</dt>
                                <dd className="min-w-0 break-words">
                                    {copy.to.join(', ')}
                                </dd>
                                {copy.cc.length > 0 && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Cc
                                        </dt>
                                        <dd className="min-w-0 break-words">
                                            {copy.cc.join(', ')}
                                        </dd>
                                    </>
                                )}
                                {copy.bcc.length > 0 && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Bcc
                                        </dt>
                                        <dd className="min-w-0 break-words">
                                            {copy.bcc.join(', ')}
                                        </dd>
                                    </>
                                )}
                                {showBooking && copy.reservationId !== null && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Booking
                                        </dt>
                                        <dd>
                                            <Link
                                                href={showReservation.url({
                                                    reservation:
                                                        copy.reservationId,
                                                })}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {copy.reservationReference}
                                            </Link>
                                        </dd>
                                    </>
                                )}
                            </dl>
                            <EmailPreview
                                subject={copy.subject}
                                html={copy.html}
                            />
                        </>
                    ) : (
                        <div className="flex flex-col gap-3" aria-busy="true">
                            <Skeleton className="h-20 w-full" />
                            <Skeleton className="h-96 w-full" />
                        </div>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
