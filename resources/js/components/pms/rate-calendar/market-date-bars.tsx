import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    Ellipsis,
    Flag,
    GraduationCap,
    PartyPopper,
} from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import { formatDate } from '@/components/pms/date-text';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import type { layoutMarketDates } from './calendar-model';

type MarketDate = App.Data.Rates.MarketDateData;

type Layout = ReturnType<typeof layoutMarketDates>;

export const MARKET_ROW_HEIGHT = 36;

const tracks = {
    public: {
        label: 'Public holidays',
        short: 'Public',
        icon: Flag,
        accent: 'text-destructive',
    },
    school: {
        label: 'School holidays',
        short: 'School',
        icon: GraduationCap,
        accent: 'text-info',
    },
    event: {
        label: 'Local events',
        short: 'Events',
        icon: PartyPopper,
        accent: 'text-warning',
    },
    mixed: {
        label: 'Holidays and events',
        short: 'Dates',
        icon: CalendarDays,
        accent: 'text-grid-muted-foreground',
    },
    more: {
        label: 'More dates',
        short: 'More',
        icon: Ellipsis,
        accent: 'text-grid-muted-foreground',
    },
};

// Match the more specific New Year names before the general celebration.
const holidayIllustrations = [
    {
        match: /krismas|christmas/i,
        path: 'M10 4 5 10h2l-5 6h16l-5-6h2L10 4ZM10 16v3',
        gold: 'M10 1v4M8 3h4',
    },
    {
        match: /tahun (?:baru|baharu) (?:cina|lunar)|chinese new year|lunar new year/i,
        path: 'M4 8.5a6 6 0 1 0 12 0 6 6 0 1 0-12 0M10 3q-5 5.5 0 11 5-5.5 0-11Z',
        gold: 'M7 2h6M7 15h6M10 15v4',
    },
    {
        match: /hari raya|aidilfitri|aidiladha|eid al/i,
        path: 'm10 2 7 7-7 7-7-7zM8 14l-2 4m6-4 2 4',
        gold: 'M6.5 5.5l7 7m0-7-7 7',
    },
    {
        match: /deepavali|diwali/i,
        path: 'M2 11h16a8 8 0 0 1-16 0Z',
        gold: 'M10 1C3 10 17 10 10 1Z',
    },
    {
        match: /merdeka|kebangsaan|hari malaysia|malaysia day|national day/i,
        path: 'M3 18V3c5-3 9 3 14 0v10c-5 3-9-3-14 0M4 8h5V3m1 5q4 2 7 0M4 10q3-1 7 0t6 0',
        gold: 'M6 5v1',
    },
    {
        match: /wesak|vesak/i,
        path: 'M10 17Q2 10 10 2q8 8 0 15ZM10 17Q2 17 1 8q5 0 9 9ZM10 17q8 0 9-9-5 0-9 9Z',
        gold: 'M10 9v5',
    },
    {
        match: /tahun (?:baru|baharu)|new year/i,
        path: 'M10 1v5m0 8v5M1 10h5m8 0h5',
        gold: 'M4 4l3 3m6 6 3 3M4 16l3-3m6-6 3-3',
    },
];

function SingleMarketDate({ date }: { date: MarketDate }) {
    const isPublic = date.source === 'malaysia_public_holidays';
    const illustration = isPublic
        ? holidayIllustrations.find(({ match }) => match.test(date.name))
        : undefined;

    return (
        <span
            className={cn(
                'flex size-full flex-col items-center justify-center gap-px px-1 text-center transition-colors',
                isPublic || date.source === 'malaysia_school_holidays'
                    ? 'bg-current/10 group-hover:bg-current/15 group-aria-expanded:bg-current/15'
                    : 'group-hover:bg-current/5 group-aria-expanded:bg-current/5',
            )}
        >
            {illustration ? (
                <svg
                    aria-hidden
                    viewBox="0 0 20 20"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.8"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    className="size-4 min-h-0"
                >
                    <path d={illustration.path} />
                    <path d={illustration.gold} className="stroke-warning" />
                </svg>
            ) : isPublic ? (
                <PartyPopper aria-hidden className="size-4 min-h-0" />
            ) : null}
            <span className="line-clamp-2 shrink-0 leading-none font-medium tracking-tight text-balance wrap-break-word text-grid-foreground">
                {date.name}
            </span>
        </span>
    );
}

function trackOf(date: MarketDate) {
    switch (date.source) {
        case 'malaysia_public_holidays':
            return tracks.public;
        case 'malaysia_school_holidays':
            return tracks.school;
        default:
            return tracks.event;
    }
}

export function MarketDateLabel({ layout }: { layout: Layout }) {
    return (
        <div className="-mx-3 flex min-w-0 flex-1 flex-col divide-y divide-grid-line self-start">
            {Array.from({ length: layout.lanes }, (_, lane) => {
                const dates = layout.bars
                    .filter((bar) => bar.lane === lane)
                    .map((bar) => bar.marketDate);
                const first = dates[0];
                const track = !first
                    ? tracks.more
                    : dates.some((date) => date.calendarId !== first.calendarId)
                      ? tracks.mixed
                      : trackOf(first);
                const label =
                    track === tracks.event ? first.calendar : track.label;
                return (
                    <div
                        key={lane}
                        className="flex items-center gap-2 px-3 text-xs font-medium text-grid-header-foreground"
                        style={{ height: MARKET_ROW_HEIGHT }}
                    >
                        <track.icon
                            aria-hidden
                            className={cn('size-3.5 shrink-0', track.accent)}
                        />
                        <span
                            className="hidden truncate lg:block"
                            title={label}
                        >
                            {label}
                        </span>
                        <span className="truncate lg:hidden" title={label}>
                            {track === tracks.event ? label : track.short}
                        </span>
                    </div>
                );
            })}
        </div>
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

export function MarketDateBars({
    layout,
    labelWidth,
    columnWidth,
    stickyLeft,
}: {
    layout: Layout;
    labelWidth: number;
    columnWidth: number;
    stickyLeft: number;
}) {
    return (
        <>
            {Array.from({ length: layout.lanes - 1 }, (_, i) => (
                <span
                    key={i}
                    aria-hidden
                    className="absolute right-0 border-t border-grid-line"
                    style={{
                        left: labelWidth,
                        top: (i + 1) * MARKET_ROW_HEIGHT - 1,
                    }}
                />
            ))}
            {layout.bars.map(
                ({ marketDate, lane, start, span, before, after }) => (
                    <MarketDatesPopover
                        key={marketDate.id}
                        dates={[marketDate]}
                        className={cn(
                            'group',
                            span > 1 && 'bg-grid-surface',
                            trackOf(marketDate).accent,
                        )}
                        style={{
                            top: lane * MARKET_ROW_HEIGHT,
                            height: MARKET_ROW_HEIGHT - 1,
                            left: labelWidth + start * columnWidth,
                            width: span * columnWidth - 1,
                        }}
                    >
                        {span === 1 ? (
                            <SingleMarketDate date={marketDate} />
                        ) : (
                            <span
                                className={cn(
                                    'flex size-full items-center px-1',
                                    marketDate.source ===
                                        'malaysia_school_holidays' &&
                                        'bg-info/10',
                                )}
                            >
                                <span
                                    aria-hidden
                                    className="absolute inset-x-1 flex items-center opacity-65 group-hover:opacity-100 group-aria-expanded:opacity-100"
                                >
                                    {before ? (
                                        <ChevronLeft className="-mr-2 size-4" />
                                    ) : (
                                        <span className="ml-1 size-1.5 rounded-full bg-current" />
                                    )}
                                    <span className="h-px flex-1 bg-current" />
                                    {after ? (
                                        <ChevronRight className="-ml-2 size-4" />
                                    ) : (
                                        <span className="mr-1 size-1.5 rounded-full bg-current" />
                                    )}
                                </span>
                                <span
                                    className={cn(
                                        'sticky mx-4 flex min-w-0 items-baseline gap-2 bg-grid-surface px-2',
                                        marketDate.source ===
                                            'malaysia_school_holidays' &&
                                            'before:absolute before:inset-0 before:-z-1 before:bg-info/10',
                                    )}
                                    style={{ left: stickyLeft }}
                                >
                                    <span className="truncate font-medium text-grid-foreground group-hover:underline group-hover:underline-offset-2">
                                        {marketDate.name}
                                    </span>
                                    {span > 2 && (
                                        <span className="shrink-0 text-grid-header-foreground tabular-nums">
                                            {untilText(marketDate.endsOn)}
                                        </span>
                                    )}
                                </span>
                            </span>
                        )}
                    </MarketDatesPopover>
                ),
            )}
            {layout.more.map(({ index, dates }) => (
                <MarketDatesPopover
                    key={index}
                    dates={dates}
                    className="text-center font-medium hover:bg-grid-hover"
                    style={{
                        top: (layout.lanes - 1) * MARKET_ROW_HEIGHT,
                        height: MARKET_ROW_HEIGHT - 1,
                        left: labelWidth + index * columnWidth,
                        width: columnWidth - 1,
                    }}
                >
                    +{dates.length} more
                </MarketDatesPopover>
            ))}
        </>
    );
}
