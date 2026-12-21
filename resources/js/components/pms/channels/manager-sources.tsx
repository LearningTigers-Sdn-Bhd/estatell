import { Link } from '@inertiajs/react';
import { ChartPie } from 'lucide-react';
import { Cell, Label, Pie, PieChart } from 'recharts';
import { OtaLogo } from '@/components/pms/channels/ota-logo';
import { EmptyState } from '@/components/pms/empty-state';
import { formatDate } from '@/components/pms/date-text';
import { buttonVariants } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { ChartContainer } from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';

type Source = App.Data.Channels.Dashboard.AdminSourceData;

const config = { bookings: { label: 'Bookings' } } satisfies ChartConfig;

/** Each OTA in list order gets the next chart token; the list beside the donut names every slice. */
const colors = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
];
const swatches = [
    'bg-chart-1',
    'bg-chart-2',
    'bg-chart-3',
    'bg-chart-4',
    'bg-chart-5',
];

function amount(value: string): string {
    return Number(value).toLocaleString('en-GB', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

/** The change from last year as a whole percentage, or "New" when there was nothing last year. */
function change(now: number, before: number): string {
    if (before === 0) {
        return now === 0 ? '—' : 'New';
    }

    const percent = Math.round((100 * (now - before)) / before);

    return `${percent > 0 ? '+' : ''}${percent}%`;
}

/**
 * Booking sources, as the channel manager's dashboard shows them: a donut with the number of new bookings in the
 * middle, and each OTA with its logo, bookings, amount and share. `compare` adds the same dates a year earlier.
 */
export function ManagerSources({
    sources,
    from,
    to,
    compare,
    detailsHref,
}: {
    sources: Source[];
    from: string;
    to: string;
    compare: boolean;
    detailsHref: string;
}) {
    const total = sources.reduce((sum, source) => sum + source.bookings, 0);
    const lastYear = sources.reduce(
        (sum, source) => sum + (source.lastYearBookings ?? 0),
        0,
    );
    const charted = sources.filter((source) => source.bookings > 0);

    return (
        <Card>
            <CardHeader className="border-b">
                <CardTitle>Booking sources</CardTitle>
                <CardAction className="text-sm text-muted-foreground tabular-nums">
                    {formatDate(from)} – {formatDate(to)}
                    {compare &&
                        ` · last year ${lastYear} (${change(total, lastYear)})`}
                </CardAction>
            </CardHeader>
            <CardContent>
                {sources.length === 0 ? (
                    <EmptyState
                        icon={ChartPie}
                        title="No new bookings on these dates"
                    />
                ) : (
                    <div className="flex flex-col items-center gap-6 sm:flex-row">
                        <ChartContainer
                            config={config}
                            className="aspect-square w-36 shrink-0"
                            role="img"
                            aria-label="New bookings by OTA"
                        >
                            <PieChart>
                                <Pie
                                    data={charted}
                                    dataKey="bookings"
                                    nameKey="name"
                                    innerRadius="86%"
                                    outerRadius="100%"
                                    stroke="var(--card)"
                                    strokeWidth={2}
                                >
                                    {charted.map((source, position) => (
                                        <Cell
                                            key={`${source.name}-${source.currency}`}
                                            fill={
                                                colors[position % colors.length]
                                            }
                                        />
                                    ))}
                                    <Label
                                        content={({ viewBox }) =>
                                            viewBox && 'cx' in viewBox ? (
                                                <text
                                                    x={viewBox.cx}
                                                    y={viewBox.cy}
                                                    textAnchor="middle"
                                                    dominantBaseline="middle"
                                                >
                                                    <tspan
                                                        x={viewBox.cx}
                                                        y={
                                                            (viewBox.cy ?? 0) -
                                                            12
                                                        }
                                                        className="fill-muted-foreground text-xs"
                                                    >
                                                        Bookings
                                                    </tspan>
                                                    <tspan
                                                        x={viewBox.cx}
                                                        y={
                                                            (viewBox.cy ?? 0) +
                                                            12
                                                        }
                                                        className="fill-foreground font-heading text-2xl font-semibold tabular-nums"
                                                    >
                                                        {total}
                                                    </tspan>
                                                </text>
                                            ) : null
                                        }
                                    />
                                </Pie>
                            </PieChart>
                        </ChartContainer>
                        <ul className="flex w-full min-w-0 flex-col gap-2 text-sm">
                            {compare && (
                                <li
                                    aria-hidden
                                    className="grid grid-cols-[minmax(0,1fr)_2.5rem_7rem_2.5rem_5rem] gap-2 text-xs text-muted-foreground"
                                >
                                    <span />
                                    <span>Now</span>
                                    <span className="text-right">Amount</span>
                                    <span className="text-right">Share</span>
                                    <span className="text-right">
                                        Last year
                                    </span>
                                </li>
                            )}
                            {sources.map((source) => {
                                const position = charted.indexOf(source);

                                return (
                                    <li
                                        key={`${source.name}-${source.currency}`}
                                        className={`grid items-center gap-2 tabular-nums ${compare ? 'grid-cols-[minmax(0,1fr)_2.5rem_7rem_2.5rem_5rem]' : 'grid-cols-[minmax(0,1fr)_3rem_8rem_3rem]'}`}
                                    >
                                        <span className="flex min-w-0 items-center gap-2">
                                            <span
                                                aria-hidden
                                                className={`size-2.5 shrink-0 rounded-full ${position === -1 ? 'bg-muted' : swatches[position % swatches.length]}`}
                                            />
                                            <OtaLogo name={source.name} />
                                            <span className="truncate">
                                                {source.name}
                                            </span>
                                        </span>
                                        <span className="text-muted-foreground">
                                            {source.bookings}
                                        </span>
                                        <span className="text-right">
                                            {source.currency}{' '}
                                            {amount(source.amount)}
                                        </span>
                                        <span className="text-right text-muted-foreground">
                                            {source.share}%
                                        </span>
                                        {compare && (
                                            <span
                                                className="text-right text-muted-foreground"
                                                title={`${source.currency ?? ''} ${amount(source.lastYearAmount ?? '0')} last year`}
                                            >
                                                {source.lastYearBookings ?? 0}{' '}
                                                <span className="text-xs">
                                                    (
                                                    {change(
                                                        source.bookings,
                                                        source.lastYearBookings ??
                                                            0,
                                                    )}
                                                    )
                                                </span>
                                            </span>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                )}
            </CardContent>
            <CardFooter className="justify-end">
                <Link
                    href={detailsHref}
                    className={buttonVariants({ variant: 'link', size: 'sm' })}
                >
                    Details
                </Link>
            </CardFooter>
        </Card>
    );
}
