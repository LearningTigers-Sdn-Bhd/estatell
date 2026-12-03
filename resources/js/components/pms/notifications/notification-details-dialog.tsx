import { ExternalLink } from 'lucide-react';
import { useState } from 'react';
import { NotificationIcon } from '@/components/pms/notification-icon';
import { buttonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { timeAgo, toneClass } from './notification-row';

type Item = App.Data.Notifications.NotificationItemData;

/**
 * The details of one notification, over the sheet (the one overlay level exception, see
 * docs/design-system/05-form-containers.md#hard-rules). Closing it returns to the same place in the list.
 * "Open record" opens the record in a new tab and is hidden when the notification has no link.
 *
 * Clicks reach the sheet behind it (`modal="trap-focus"`), so clicking another row switches: the Dialog closes, and
 * once its close animation ends it opens again with the new notification.
 */
export function NotificationDetailsDialog({
    item,
    onClose,
}: {
    item: Item | null;
    onClose: () => void;
}) {
    const [shown, setShown] = useState<Item | null>(item);
    const [open, setOpen] = useState(item !== null);
    const [closing, setClosing] = useState(false);
    const [next, setNext] = useState<Item | null>(null);
    const [previousItem, setPreviousItem] = useState<Item | null>(item);

    // Follow the notification the sheet asks for: close first when another one replaces the one on screen.
    if (item !== previousItem) {
        setPreviousItem(item);

        if (item === null) {
            setNext(null);

            if (open) {
                setOpen(false);
                setClosing(true);
            }
        } else if (closing) {
            setNext(item);
        } else if (!open || shown === null) {
            setShown(item);
            setOpen(true);
        } else if (item.id !== shown.id) {
            setNext(item);
            setOpen(false);
            setClosing(true);
        } else {
            setShown(item);
        }
    }

    const finished = (isOpen: boolean) => {
        if (isOpen) {
            return;
        }

        setClosing(false);

        if (next !== null) {
            setShown(next);
            setNext(null);
            setOpen(true);
        }
    };

    return (
        <Dialog
            open={open}
            modal="trap-focus"
            onOpenChange={(isOpen, details) => {
                const target = details.event?.target;

                // A press on another row is a switch: the row's click picks the next notification.
                if (
                    !isOpen &&
                    !(
                        target instanceof Element &&
                        target.closest('[data-notification-row]')
                    )
                ) {
                    onClose();
                }
            }}
            onOpenChangeComplete={finished}
        >
            {shown && (
                <DialogContent className="flex min-h-64 flex-col sm:max-w-lg">
                    <DialogHeader className="flex-1 gap-4">
                        <div className="flex items-center gap-3 pr-8">
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                <NotificationIcon
                                    name={shown.featureIcon ?? shown.icon}
                                    className="size-4"
                                />
                            </span>
                            <div className="flex min-w-0 flex-col">
                                <span className="truncate font-medium">
                                    {shown.featureLabel ?? 'Notification'}
                                </span>
                                <span className="truncate text-xs text-muted-foreground tabular-nums">
                                    {shown.propertyName} · {timeAgo(shown)}
                                </span>
                            </div>
                        </div>
                        <div className="flex flex-col gap-2">
                            <DialogTitle className="flex items-start gap-2">
                                <NotificationIcon
                                    name={shown.icon}
                                    className={cn(
                                        'mt-0.5 size-4 shrink-0',
                                        toneClass(shown.tone),
                                    )}
                                />
                                {shown.title}
                            </DialogTitle>
                            {shown.body && (
                                <DialogDescription className="whitespace-pre-line">
                                    {shown.body}
                                </DialogDescription>
                            )}
                        </div>
                    </DialogHeader>
                    <DialogFooter showCloseButton>
                        {shown.url && (
                            <a
                                href={shown.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={buttonVariants()}
                            >
                                <ExternalLink data-icon="inline-start" />
                                Open record
                            </a>
                        )}
                    </DialogFooter>
                </DialogContent>
            )}
        </Dialog>
    );
}
