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
import { rowMeta, toneClass } from './notification-row';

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
                    <DialogHeader className="flex-1">
                        <div className="flex items-center gap-2 text-muted-foreground">
                            {item.featureIcon && (
                                <NotificationIcon
                                    name={item.featureIcon}
                                    className="size-4"
                                />
                            )}
                            <span className="text-xs">{rowMeta(item)}</span>
                        </div>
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
