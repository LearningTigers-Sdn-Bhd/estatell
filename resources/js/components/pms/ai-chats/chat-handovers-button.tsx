import { Link, useHttp, usePage } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { buttonVariants } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { count, index } from '@/routes/ai-chats';
import { index as otaIndex } from '@/routes/ai-chats/ota';

/** How often the button checks the count, like the bell. There is no push (no Reverb). */
const CHECK_EVERY_MS = 60_000;

/**
 * The navbar button for Chat handovers: the Handed over count plus the OTA guests waiting for a reply (up to "99+",
 * hidden at 0), checked every 60 seconds while the tab is visible. It opens the Handed over tab, or the OTA messages
 * tab when only OTA guests wait or the AI assistant is off. See docs/35-ai-assistant/03-places-and-routes.md#chat-handovers-inbox.
 */
export function ChatHandoversButton({
    propertyCode,
}: {
    propertyCode: string;
}) {
    const { chatInbox } = usePage().props;
    const [counts, setCounts] = useState({
        handedOverCount: 0,
        otaWaitingCount: 0,
    });
    const http = useHttp<
        Record<string, never>,
        { handedOverCount: number; otaWaitingCount: number }
    >({});

    useEffect(() => {
        let current = true;

        const check = () => {
            if (document.visibilityState !== 'visible') {
                return;
            }

            http.get(count.url({ property: propertyCode }))
                .then((response) => {
                    if (current) {
                        setCounts(response);
                    }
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
        // The check runs on mount and then on a timer.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [propertyCode]);

    const waiting = counts.handedOverCount + counts.otaWaitingCount;
    const label =
        waiting > 0 ? `Chat handovers (${waiting} waiting)` : 'Chat handovers';
    const opensOta =
        chatInbox.ota &&
        (!chatInbox.ai ||
            (counts.handedOverCount === 0 && counts.otaWaitingCount > 0));

    return (
        <Tooltip>
            <TooltipTrigger
                render={
                    <Link
                        href={(opensOta ? otaIndex : index).url({
                            property: propertyCode,
                        })}
                        aria-label={label}
                        className={buttonVariants({
                            variant: 'ghost',
                            size: 'icon',
                            className: 'relative',
                        })}
                    />
                }
            >
                <Bot />
                {waiting > 0 && (
                    <Badge className="pointer-events-none absolute -top-1 -right-1 tabular-nums">
                        {waiting > 99 ? '99+' : waiting}
                    </Badge>
                )}
            </TooltipTrigger>
            <TooltipContent side="bottom">{label}</TooltipContent>
        </Tooltip>
    );
}
