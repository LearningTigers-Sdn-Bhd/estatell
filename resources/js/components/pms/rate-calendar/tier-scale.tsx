import {
    percentLabel,
    tierSteps,
} from '@/components/pms/rate-calendar/dynamic-tiers';
import type {
    TierRow,
    TierStep,
} from '@/components/pms/rate-calendar/dynamic-tiers';
import { cn } from '@/lib/utils';

/** Steps narrower than this have no room for their label. The rows below still say it. */
const MIN_LABEL_WIDTH = 7;

/** Pixels for the tallest rise and the deepest drop together. */
const BAR_AREA = 96;

const LABEL_HEIGHT = 28;

/**
 * What a night sells at, from an empty room type on the left to a full one on the right. The line in the middle is the
 * saved rate: a step above it raises the rate, a step below it lowers the rate. It follows the rows as staff type.
 */
export function TierScale({
    rows,
    on,
    tonight,
}: {
    rows: TierRow[];
    on: boolean;
    /** Tonight's occupancy, marked with a line. Undefined shows no line. */
    tonight: number | undefined;
}) {
    const steps = tierSteps(rows);
    const percents = steps.map((step) => step.percent);
    const highest = Math.max(...percents, 0);
    const lowest = Math.max(...percents.map((percent) => -percent), 0);
    // One scale for both sides, so 10% down is as tall as 10% up.
    const pixels = BAR_AREA / Math.max(highest + lowest, 1);

    return (
        <div
            role="img"
            aria-label={steps
                .map(
                    (step) =>
                        `From ${step.from}% occupancy: ${percentLabel(step.percent)}`,
                )
                .join('. ')
                .concat(tonight === undefined ? '' : `. Tonight: ${tonight}%`)}
            className={cn(
                'relative pt-7 transition-opacity',
                !on && 'opacity-50',
            )}
        >
            {tonight !== undefined && (
                <TonightLine occupancy={Math.min(tonight, 100)} />
            )}
            <div aria-hidden className="flex">
                {steps.map((step) => {
                    const bar = {
                        height: Math.max(Math.abs(step.percent) * pixels, 3),
                    };

                    return (
                        <div
                            key={step.from}
                            style={{ width: `${step.to - step.from}%` }}
                        >
                            <div
                                className="flex flex-col justify-end"
                                style={{
                                    height: highest * pixels + LABEL_HEIGHT,
                                }}
                            >
                                {step.percent >= 0 && <StepLabel step={step} />}
                                {step.percent > 0 && (
                                    <div
                                        className="mx-px rounded-t-md bg-primary transition-[height] motion-reduce:transition-none"
                                        style={bar}
                                    />
                                )}
                            </div>
                            <div className="h-0.5 bg-muted-foreground/50" />
                            {lowest > 0 && (
                                <div
                                    style={{
                                        height: lowest * pixels + LABEL_HEIGHT,
                                    }}
                                >
                                    {step.percent < 0 && (
                                        <>
                                            <div
                                                className="mx-px rounded-b-md bg-info transition-[height] motion-reduce:transition-none"
                                                style={bar}
                                            />
                                            <StepLabel step={step} />
                                        </>
                                    )}
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
            <div
                aria-hidden
                className="relative mt-2 h-4 text-xs text-muted-foreground tabular-nums"
            >
                <span className="absolute left-0">0%</span>
                {steps
                    .filter(
                        (step) =>
                            step.from >= MIN_LABEL_WIDTH &&
                            step.from <= 100 - MIN_LABEL_WIDTH &&
                            step.to - step.from >= MIN_LABEL_WIDTH,
                    )
                    .map((step) => (
                        <span
                            key={step.from}
                            className={cn(
                                'absolute -translate-x-1/2',
                                // No room beside 0% and 100% on a phone.
                                (step.from < 15 || step.from > 80) &&
                                    'max-sm:hidden',
                            )}
                            style={{ left: `${step.from}%` }}
                        >
                            {step.from}%
                        </span>
                    ))}
                <span className="absolute right-0">100%</span>
            </div>
        </div>
    );
}

function StepLabel({ step }: { step: TierStep }) {
    if (step.to - step.from < MIN_LABEL_WIDTH) {
        return null;
    }

    return (
        <span
            className={cn(
                'relative flex h-7 shrink-0 items-center justify-center text-xs whitespace-nowrap tabular-nums sm:text-sm',
                step.percent === 0
                    ? 'text-muted-foreground'
                    : 'font-medium text-foreground',
            )}
        >
            {percentLabel(step.percent)}
        </span>
    );
}

function TonightLine({ occupancy }: { occupancy: number }) {
    return (
        <div
            aria-hidden
            className="pointer-events-none absolute top-0 bottom-6 border-l border-dashed border-foreground/60"
            style={{ left: `${occupancy}%` }}
        >
            <span
                className={cn(
                    'absolute top-0 text-xs font-medium whitespace-nowrap tabular-nums',
                    occupancy > 60 ? 'right-1.5' : 'left-1.5',
                )}
            >
                Tonight {occupancy}%
            </span>
        </div>
    );
}
