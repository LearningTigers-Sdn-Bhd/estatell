import { MapPin, PartyPopper } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { dayText, dayTile } from '@/components/pms/market-date-text';
import { Badge } from '@/components/ui/badge';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import type { MarketSegment } from './calendar-model';

type MarketDate = App.Data.Rates.MarketDateData;

export const MARKET_ROW_HEIGHT = 24;

/** The colours of a date by its calendar: its days on the row, and its tile and dot in the details. */
const tones = {
    public: {
        row: 'bg-destructive/10 group-hover:bg-destructive/20 group-aria-expanded:bg-destructive/20',
        tile: 'bg-destructive/10',
        dot: 'bg-destructive',
    },
    school: {
        row: 'bg-info/10 group-hover:bg-info/20 group-aria-expanded:bg-info/20',
        tile: 'bg-info/10',
        dot: 'bg-info',
    },
    event: {
        row: 'bg-warning/10 group-hover:bg-warning/20 group-aria-expanded:bg-warning/20',
        tile: 'bg-warning/10',
        dot: 'bg-warning',
    },
};

function toneOf(date: MarketDate) {
    switch (date.source) {
        case 'malaysia_public_holidays':
            return tones.public;
        case 'malaysia_school_holidays':
            return tones.school;
        default:
            return tones.event;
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

/** One date in the details: a tile with its first day, its name and days, then its calendar and city. */
function MarketDateDetails({ date }: { date: MarketDate }) {
    const tile = dayTile(date.startsOn);
    const tone = toneOf(date);

    return (
        <li className="flex gap-3 p-3">
            <span
                className={cn(
                    'flex size-11 shrink-0 flex-col items-center justify-center rounded-lg leading-tight',
                    tone.tile,
                )}
            >
                <span className="font-semibold tabular-nums">{tile.day}</span>
                <span className="text-xs">{tile.month}</span>
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="font-medium">{date.name}</span>
                <span className="text-xs tabular-nums">{dayText(date)}</span>
                <span className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    <span className="flex items-center gap-1.5">
                        <span
                            aria-hidden
                            className={cn(
                                'size-1.5 shrink-0 rounded-full',
                                tone.dot,
                            )}
                        />
                        {date.calendar}
                    </span>
                    {date.city && (
                        <span className="flex items-center gap-1">
                            <MapPin aria-hidden className="size-3 shrink-0" />
                            {date.city}
                        </span>
                    )}
                    {date.mayChange && (
                        <Badge variant="secondary">May change</Badge>
                    )}
                </span>
            </div>
        </li>
    );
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
            <PopoverContent
                align="start"
                aria-label="Holidays and events"
                className="w-80 gap-0 rounded-xl p-0"
            >
                <ul className="divide-y">
                    {dates.map((date) => (
                        <MarketDateDetails key={date.id} date={date} />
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
                    toneOf(dates[0]).row,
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
