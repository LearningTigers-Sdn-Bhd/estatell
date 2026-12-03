import { Link, useHttp } from '@inertiajs/react';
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

/** How often the button checks the count, like the bell. There is no push (no Reverb). */
const CHECK_EVERY_MS = 60_000;

/**
 * The navbar button for Chat handovers: the Handed over count (up to "99+", hidden at 0), checked every 60 seconds
 * while the tab is visible, linking to the Handed over tab. See docs/35-ai-assistant/03-places-and-routes.md#chat-handovers-inbox.
 */
export function ChatHandoversButton({
    propertyCode,
}: {
    propertyCode: string;
}) {
    const [handedOverCount, setHandedOverCount] = useState(0);
    const http = useHttp<Record<string, never>, { handedOverCount: number }>(
        {},
    );

    useEffect(() => {
        let current = true;

        const check = () => {
            if (document.visibilityState !== 'visible') {
                return;
            }

            http.get(count.url({ property: propertyCode }))
                .then((response) => {
                    if (current) {
                        setHandedOverCount(response.handedOverCount);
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

    const label =
        handedOverCount > 0
            ? `Chat handovers (${handedOverCount} waiting)`
            : 'Chat handovers';

    return (
        <Tooltip>
            <TooltipTrigger
                render={
                    <Link
                        href={index.url({ property: propertyCode })}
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
                {handedOverCount > 0 && (
                    <Badge className="pointer-events-none absolute -top-1 -right-1 tabular-nums">
                        {handedOverCount > 99 ? '99+' : handedOverCount}
                    </Badge>
                )}
            </TooltipTrigger>
            <TooltipContent side="bottom">{label}</TooltipContent>
        </Tooltip>
    );
}
