import { Check, Minus, Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { DemoDialog, TypedText } from '@/components/pms/demo-dialog';
import type { DemoPosition, DemoStep } from '@/components/pms/demo-dialog';
import { addPercents } from '@/components/pms/rate-calendar/dynamic-holidays';
import {
    changedPrice,
    EXAMPLE_TIERS,
    percentAt,
    percentLabel,
} from '@/components/pms/rate-calendar/dynamic-tiers';
import type { TierRow } from '@/components/pms/rate-calendar/dynamic-tiers';
import { cn } from '@/lib/utils';

type Target =
    | 'example'
    | 'from'
    | 'percent'
    | 'holiday'
    | 'nights'
    | 'scope'
    | 'switch'
    | 'save';

const allSteps: DemoStep<Target>[] = [
    {
        target: 'example',
        title: 'Start with the example',
        text: 'It fills in four tiers for you to change. You can also add your own with Add tier.',
    },
    {
        target: 'from',
        title: 'Set when a tier starts',
        text: 'This tier now starts when 60% of a room type is booked for the night, like 6 of 10 rooms. Each room type is counted on its own.',
    },
    {
        target: 'percent',
        title: 'Set how much the rate changes',
        text: 'Plus raises the rate and minus lowers it. Below 0, guests pay less than your saved rate.',
    },
    {
        target: 'holiday',
        title: 'Add your holidays',
        text: 'Open the Holidays and events tab. Pick a calendar, such as all public holidays, or one date in it. Its percentage is added to the one by occupancy.',
    },
    {
        target: 'nights',
        title: 'Check your next nights',
        text: 'You see the new prices of one room type before you save. Green nights cost more, blue nights cost less.',
    },
    {
        target: 'scope',
        title: 'Choose where it applies',
        text: 'Pick the rate plans and room types. Packages, day use and complimentary plans cannot be picked and keep their price.',
    },
    {
        target: 'switch',
        title: 'Turn it on',
        text: 'While it is off, every night sells at its saved rate.',
    },
    {
        target: 'save',
        title: 'Save it',
        text: 'New bookings now use these prices, also on your website and channels. Bookings already made keep their price.',
    },
];

/** The percent of the holiday in the drawing. */
const HOLIDAY_PERCENT = 20;

/** The tier the cursor changes. */
const EDITED = 2;

const SAVED_PRICE = '200';

const nights = [
    { day: 'Tonight', occupancy: 24 },
    { day: 'Thu', occupancy: 45 },
    { day: 'Fri', occupancy: 64 },
    { day: 'Sat', occupancy: 78, holiday: true },
    { day: 'Sun', occupancy: 93 },
];

/** The Dynamic rates page, drawn small and filled in up to the current step. */
function DemoPage({
    step,
    clicked,
    still,
    steps,
}: DemoPosition & { steps: DemoStep<Target>[] }) {
    const at = (target: Target) => {
        const own = steps.findIndex((item) => item.target === target);

        return {
            active: step === own && clicked,
            done: step > own || (step === own && clicked),
        };
    };
    const example = at('example');
    const from = at('from');
    const percent = at('percent');
    const holidays = steps.some((item) => item.target === 'holiday');
    const holiday = at('holiday');
    const scope = at('scope');
    const on = at('switch');
    const save = at('save');
    const rows: TierRow[] = !example.done
        ? []
        : EXAMPLE_TIERS.map((row, index) =>
              index === EDITED
                  ? {
                        occupancy_from: from.done ? '60' : row.occupancy_from,
                        percent: percent.done ? '20' : row.percent,
                    }
                  : row,
          );

    return (
        <div className="flex h-full flex-col gap-1.5 p-3 text-xs">
            <div className="flex items-center justify-between">
                <span className="text-sm font-semibold">Dynamic rates</span>
                <span
                    data-demo="switch"
                    className={cn(
                        'flex items-center gap-2 rounded-md border bg-background px-2 py-1 font-medium transition-shadow',
                        on.active && 'border-ring ring-3 ring-ring/50',
                    )}
                >
                    {on.done ? 'On' : 'Off'}
                    <span
                        className={cn(
                            'flex h-4 w-7 items-center rounded-full p-0.5 transition-colors',
                            on.done ? 'bg-primary' : 'bg-input',
                        )}
                    >
                        <span
                            className={cn(
                                'size-3 rounded-full bg-background transition-transform',
                                on.done && 'translate-x-3',
                            )}
                        />
                    </span>
                </span>
            </div>
            <div
                data-demo="nights"
                className={cn(
                    'grid grid-cols-5 divide-x overflow-hidden rounded-lg border bg-background text-center tabular-nums transition-shadow',
                    at('nights').active && 'border-ring ring-3 ring-ring/50',
                )}
            >
                {nights.map(({ day, occupancy, holiday: onHoliday }) => {
                    const change = addPercents(
                        percentAt(rows, occupancy),
                        holidays && onHoliday && holiday.done
                            ? HOLIDAY_PERCENT
                            : 0,
                    );

                    return (
                        <span
                            key={day}
                            className={cn(
                                'flex flex-col py-1.5 transition-colors',
                                change > 0 && 'bg-primary/10',
                                change < 0 && 'bg-info/10',
                            )}
                        >
                            <span className="text-muted-foreground">{day}</span>
                            <span className="text-sm font-semibold">
                                {changedPrice(SAVED_PRICE, change)}
                            </span>
                            <span className="text-muted-foreground">
                                {occupancy}%
                            </span>
                        </span>
                    );
                })}
            </div>
            <div className="shrink-0 overflow-hidden rounded-lg border bg-background">
                {holidays && (
                    <div className="flex border-b text-center font-medium">
                        <DemoTab open={!holiday.done}>By occupancy</DemoTab>
                        <DemoTab
                            target="holiday"
                            open={holiday.done}
                            active={holiday.active}
                        >
                            Holidays and events
                        </DemoTab>
                    </div>
                )}
                <div className="flex h-28 flex-col justify-center">
                    {holidays && holiday.done ? (
                        <span className="mb-auto flex h-8 items-center gap-1.5 border-b px-2">
                            <DemoBox active={false} className="min-w-0">
                                <span className="truncate">
                                    Public holidays
                                </span>
                            </DemoBox>
                            <DemoBox active={false} className="shrink-0">
                                All dates
                            </DemoBox>
                            <DemoBox
                                active={holiday.active}
                                className="ml-auto shrink-0"
                            >
                                {percentLabel(HOLIDAY_PERCENT)}
                            </DemoBox>
                        </span>
                    ) : !example.done ? (
                        <span className="flex flex-col items-center gap-2">
                            <span className="font-medium">No tiers yet</span>
                            <span
                                data-demo="example"
                                className="rounded-md bg-primary px-3 py-1.5 font-medium text-primary-foreground"
                            >
                                Use the example
                            </span>
                        </span>
                    ) : (
                        rows.map((row, index) => (
                            <DemoTier
                                key={index}
                                row={row}
                                edited={index === EDITED}
                                fromActive={from.active}
                                percentActive={percent.active}
                                typing={!still}
                            />
                        ))
                    )}
                </div>
            </div>
            <div className="mt-auto flex items-end justify-between gap-3">
                <span className="flex min-w-0 flex-1 flex-col gap-1">
                    <span className="font-medium">Room types</span>
                    <span
                        data-demo="scope"
                        className={cn(
                            'flex h-7 items-center gap-1 rounded-md border bg-background px-1.5 transition-shadow',
                            scope.active && 'border-ring ring-3 ring-ring/50',
                        )}
                    >
                        {(scope.done
                            ? ['Garden Room', 'Sea View']
                            : ['All room types']
                        ).map((name) => (
                            <span
                                key={name}
                                className="truncate rounded bg-muted px-1.5 py-0.5 font-medium"
                            >
                                {name}
                            </span>
                        ))}
                    </span>
                </span>
                <span
                    data-demo="save"
                    className={cn(
                        'flex h-7 shrink-0 items-center gap-1 rounded-md bg-primary px-3 font-medium text-primary-foreground transition-transform',
                        save.active && 'scale-95 ring-3 ring-ring/50',
                    )}
                >
                    {save.done && <Check className="size-3" />}
                    {save.done ? 'Saved' : 'Save'}
                </span>
            </div>
        </div>
    );
}

function DemoTab({
    target,
    open,
    active = false,
    children,
}: {
    target?: Target;
    open: boolean;
    active?: boolean;
    children: ReactNode;
}) {
    return (
        <span
            data-demo={target}
            className={cn(
                'flex-1 truncate border-b-2 px-2 py-0.5 transition-colors',
                open
                    ? 'border-foreground'
                    : 'border-transparent text-muted-foreground',
                active && 'bg-muted',
            )}
        >
            {children}
        </span>
    );
}

function DemoTier({
    row,
    edited,
    fromActive,
    percentActive,
    typing,
}: {
    row: TierRow;
    /** The cursor goes to the fields of this row. */
    edited: boolean;
    fromActive: boolean;
    percentActive: boolean;
    typing: boolean;
}) {
    return (
        <span className="flex h-7 items-center gap-1.5 border-t px-2 whitespace-nowrap text-muted-foreground tabular-nums first:border-t-0">
            <span className="text-[11px]">When occupancy is</span>
            <DemoBox
                target={edited ? 'from' : undefined}
                active={edited && fromActive}
                className="w-12"
            >
                {edited && fromActive && typing ? (
                    <TypedText text={row.occupancy_from} />
                ) : (
                    row.occupancy_from
                )}
                %
            </DemoBox>
            <span className="text-[11px] max-sm:hidden">
                or more, change the rate
            </span>
            <DemoBox
                active={edited && percentActive}
                className="ml-auto w-19 justify-between"
            >
                <Minus className="size-3 text-muted-foreground" />
                {row.percent}%
                <span data-demo={edited ? 'percent' : undefined}>
                    <Plus className="size-3 text-muted-foreground" />
                </span>
            </DemoBox>
        </span>
    );
}

function DemoBox({
    target,
    active,
    className,
    children,
}: {
    target?: Target;
    active: boolean;
    className: string;
    children: ReactNode;
}) {
    return (
        <span
            data-demo={target}
            className={cn(
                'flex h-5 items-center rounded border px-1.5 font-medium text-foreground transition-shadow',
                active && 'border-ring ring-2 ring-ring/50',
                className,
            )}
        >
            {children}
        </span>
    );
}

/** Shows a first-time user how dynamic rates work. The page behind is the real form, so it only closes. */
export function DynamicRatesDemo({
    holidays,
}: {
    /** Whether the page has the holidays. */
    holidays: boolean;
}) {
    const steps = allSteps.filter(
        (step) => holidays || step.target !== 'holiday',
    );

    return (
        <DemoDialog
            title="How to use dynamic rates"
            steps={steps}
            drawing={(position) => <DemoPage {...position} steps={steps} />}
        />
    );
}
