import {
    BedDouble,
    BookOpen,
    CalendarCheck,
    ConciergeBell,
    Headset,
    Link,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/** The icon of each tool a TOOL block may call, keyed by the tool's code name. */
const toolIcons = new Map<string, LucideIcon>([
    ['PropertyFacts', BookOpen],
    ['CheckRoomsAndPrices', BedDouble],
    ['SendQuoteLink', Link],
    ['ReadMyStay', CalendarCheck],
    ['MakeGuestRequest', ConciergeBell],
    ['HandOver', Headset],
]);

/**
 * A tool's icon on a rounded violet tile, the TOOL block's swatch colour, so every tool reads as a tool. With no tool
 * it shows a grey wrench. Always next to the tool's name, so it is not read aloud.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#inputs.
 */
export function AiToolIcon({
    tool,
    size = 'default',
    className,
}: {
    tool: string | null;
    size?: 'default' | 'sm';
    className?: string;
}) {
    const Icon = (tool && toolIcons.get(tool)) || Wrench;

    return (
        <span
            aria-hidden
            className={cn(
                'flex shrink-0 items-center justify-center rounded-md',
                size === 'sm' ? 'size-6' : 'size-8',
                tool
                    ? 'bg-swatch-violet/15 text-swatch-violet'
                    : 'bg-muted text-muted-foreground',
                className,
            )}
        >
            <Icon className={size === 'sm' ? 'size-3.5' : 'size-4'} />
        </span>
    );
}
