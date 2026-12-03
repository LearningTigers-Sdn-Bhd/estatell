import { ExternalLink } from 'lucide-react';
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
 */
export function NotificationDetailsDialog({
    item,
    onClose,
}: {
    item: Item | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={item !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            {item && (
                <DialogContent className="flex min-h-64 flex-col sm:max-w-lg">
                    <DialogHeader className="flex-1 gap-4">
                        <div className="flex items-center gap-3 pr-8">
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                <NotificationIcon
                                    name={item.featureIcon ?? item.icon}
                                    className="size-4"
                                />
                            </span>
                            <div className="flex min-w-0 flex-col">
                                <span className="truncate font-medium">
                                    {item.featureLabel ?? 'Notification'}
                                </span>
                                <span className="truncate text-xs text-muted-foreground tabular-nums">
                                    {item.propertyName} · {timeAgo(item)}
                                </span>
                            </div>
                        </div>
                        <div className="flex flex-col gap-2">
                            <DialogTitle className="flex items-start gap-2">
                                <NotificationIcon
                                    name={item.icon}
                                    className={cn(
                                        'mt-0.5 size-4 shrink-0',
                                        toneClass(item.tone),
                                    )}
                                />
                                {item.title}
                            </DialogTitle>
                            {item.body && (
                                <DialogDescription className="whitespace-pre-line">
                                    {item.body}
                                </DialogDescription>
                            )}
                        </div>
                    </DialogHeader>
                    <DialogFooter showCloseButton>
                        {item.url && (
                            <a
                                href={item.url}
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
