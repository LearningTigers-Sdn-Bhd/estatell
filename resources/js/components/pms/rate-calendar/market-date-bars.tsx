import { PartyPopper } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { formatDate } from '@/components/pms/date-text';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import type { MarketSegment } from './calendar-model';

type MarketDate = App.Data.Rates.MarketDateData;

export const MARKET_ROW_HEIGHT = 24;

function tintOf(date: MarketDate): string {
    switch (date.source) {
        case 'malaysia_public_holidays':
            return 'bg-destructive/10 group-hover:bg-destructive/20 group-aria-expanded:bg-destructive/20';
        case 'malaysia_school_holidays':
            return 'bg-info/10 group-hover:bg-info/20 group-aria-expanded:bg-info/20';
        default:
            return 'bg-warning/10 group-hover:bg-warning/20 group-aria-expanded:bg-warning/20';
    }
}

export function MarketDateLabel() {
    return (
        <span className="flex min-w-0 items-center gap-2 text-xs font-medium text-grid-header-foreground">
            <PartyPopper aria-hidden className="size-3.5 shrink-0" />
            <span className="truncate max-lg:hidden">Holidays and events</span>
            <span className="truncate lg:hidden">Holidays</span>
        </span>
    );
}

/** "until 31 Dec" */
function untilText(date: string): string {
    const [year, month, day] = date.split('-').map(Number);

    return `until ${new Date(year, month - 1, day).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}`;
}

/** A button on the row that opens the details of its dates. */
function MarketDatesPopover({
    dates,
    className,
    style,
    children,
}: {
    dates: MarketDate[];
    className: string;
    style: CSSProperties;
    children: ReactNode;
}) {
    const names = dates.map((date) => date.name).join(', ');

    return (
        <Popover>
            <PopoverTrigger
                aria-label={names}
                title={names}
                // `overflow-clip`, not hidden: a hidden overflow would stop the name from sticking.
                className={cn(
                    'pointer-events-auto absolute cursor-pointer overflow-clip text-left text-xs text-grid-foreground transition-colors outline-none focus-visible:inset-ring-2 focus-visible:inset-ring-ring',
                    className,
                )}
                style={style}
            >
                {children}
            </PopoverTrigger>
            <PopoverContent align="start">
                <ul className="flex flex-col gap-3">
                    {dates.map((date) => (
                        <li key={date.id} className="flex flex-col gap-0.5">
                            <span className="font-medium">{date.name}</span>
                            <span className="text-xs text-muted-foreground">
                                {[
                                    date.startsOn === date.endsOn
                                        ? formatDate(date.startsOn)
                                        : `${formatDate(date.startsOn)} – ${formatDate(date.endsOn)}`,
                                    date.city,
                                    date.calendar,
                                    date.mayChange ? 'Date may change' : null,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </li>
                    ))}
                </ul>
            </PopoverContent>
        </Popover>
    );
}

/** The holidays and events of the range on one row. A click on a day lists all of its dates. */
export function MarketDateBars({
    segments,
    labelWidth,
    columnWidth,
    stickyLeft,
}: {
    segments: MarketSegment[];
    labelWidth: number;
    columnWidth: number;
    stickyLeft: number;
}) {
    return segments.map(({ dates, start, span, hidden }) => (
        <MarketDatesPopover
            key={start}
            dates={dates}
            className="group bg-grid-surface"
            style={{
                top: 0,
                height: MARKET_ROW_HEIGHT - 1,
                left: labelWidth + start * columnWidth,
                width: span * columnWidth - 1,
            }}
        >
            <span
                className={cn(
                    'flex size-full items-center transition-colors',
                    span === 1 && 'justify-center',
                    tintOf(dates[0]),
                )}
            >
                <span
                    className={cn(
                        'sticky flex min-w-0 items-baseline gap-1.5',
                        span === 1 ? 'px-1' : 'px-2',
                    )}
                    style={{ left: stickyLeft }}
                >
                    <span className="truncate font-medium">
                        {dates[0].name}
                    </span>
                    {span > 2 && (
                        <span className="shrink-0 text-grid-header-foreground tabular-nums">
                            {untilText(dates[0].endsOn)}
                        </span>
                    )}
                    {hidden > 0 && (
                        <span className="shrink-0 text-grid-header-foreground tabular-nums">
                            +{hidden}
                        </span>
                    )}
                </span>
            </span>
        </MarketDatesPopover>
    ));
}
