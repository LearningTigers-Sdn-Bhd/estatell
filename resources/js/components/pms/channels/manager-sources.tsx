import { Link } from '@inertiajs/react';
import { ChartPie } from 'lucide-react';
import { Cell, Label, Pie, PieChart } from 'recharts';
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

/**
 * Booking sources, as the channel manager's dashboard shows them: a donut with the number of new bookings in the
 * middle, and each OTA with its bookings, amount and share.
 */
export function ManagerSources({
    sources,
    from,
    detailsHref,
}: {
    sources: Source[];
    from: string;
    detailsHref: string;
}) {
    const total = sources.reduce((sum, source) => sum + source.bookings, 0);

    return (
        <Card>
            <CardHeader className="border-b">
                <CardTitle>Booking sources</CardTitle>
                <CardAction className="text-sm text-muted-foreground tabular-nums">
                    {formatDate(from)} – today
                </CardAction>
            </CardHeader>
            <CardContent>
                {sources.length === 0 ? (
                    <EmptyState
                        icon={ChartPie}
                        title="No new bookings in the last 30 days"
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
                                    data={sources}
                                    dataKey="bookings"
                                    nameKey="name"
                                    innerRadius="86%"
                                    outerRadius="100%"
                                    stroke="var(--card)"
                                    strokeWidth={2}
                                >
                                    {sources.map((source, position) => (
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
                            {sources.map((source, position) => (
                                <li
                                    key={`${source.name}-${source.currency}`}
                                    className="grid grid-cols-[minmax(0,1fr)_3rem_8rem_3rem] items-center gap-2 tabular-nums"
                                >
                                    <span className="flex min-w-0 items-center gap-2">
                                        <span
                                            aria-hidden
                                            className={`size-2.5 shrink-0 rounded-full ${swatches[position % swatches.length]}`}
                                        />
                                        <span className="truncate">
                                            {source.name}
                                        </span>
                                    </span>
                                    <span className="text-muted-foreground">
                                        {source.bookings}
                                    </span>
                                    <span className="text-right">
                                        {source.currency}{' '}
                                        {Number(source.amount).toLocaleString(
                                            'en-GB',
                                            {
                                                minimumFractionDigits: 2,
                                                maximumFractionDigits: 2,
                                            },
                                        )}
                                    </span>
                                    <span className="text-right text-muted-foreground">
                                        {source.share}%
                                    </span>
                                </li>
                            ))}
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
