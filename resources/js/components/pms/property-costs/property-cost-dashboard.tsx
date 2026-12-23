import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Label,
    Pie,
    PieChart,
    XAxis,
    YAxis,
} from 'recharts';
import { formatMoney } from '@/components/pms/money-text';
import {
    Card,
    CardAction,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    ChartContainer,
    ChartLegend,
    ChartLegendContent,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

type Summary = App.Data.OwnerStatements.PropertyCostSummaryData;
type Currency = App.Data.Property.CurrencyData | null;

/** Monthly costs are green, one-offs amber: two hues, so the stacked bars read apart. */
const trendConfig = {
    recurring: { label: 'Monthly', color: 'oklch(0.696 0.17 162.48)' },
    oneOff: { label: 'One-off', color: 'oklch(0.769 0.188 70.08)' },
} satisfies ChartConfig;

/** One hue per category, fixed, so Utilities is the same colour in every month. */
const categoryColors: Record<string, string> = {
    electricity: 'oklch(0.795 0.16 90)',
    water: 'oklch(0.715 0.14 215)',
    internet: 'oklch(0.55 0.2 275)',
    laundry: 'oklch(0.72 0.12 330)',
    service: 'oklch(0.6 0.12 190)',
    check_in: 'oklch(0.68 0.15 140)',
    check_out: 'oklch(0.58 0.14 30)',
    utilities: 'oklch(0.623 0.19 260)',
    maintenance: 'oklch(0.7 0.18 45)',
    cleaning: 'oklch(0.696 0.17 162.48)',
    supplies: 'oklch(0.627 0.2 303)',
    insurance: 'oklch(0.645 0.22 16)',
    management: 'oklch(0.715 0.14 215)',
    other: 'oklch(0.62 0.02 106)',
};

/** Hues for the categories a property added itself. */
const ownCategoryColors = [
    'oklch(0.65 0.18 350)',
    'oklch(0.6 0.15 230)',
    'oklch(0.75 0.15 120)',
    'oklch(0.55 0.15 320)',
    'oklch(0.7 0.13 70)',
    'oklch(0.6 0.11 170)',
];

function categoryColor(category: string): string {
    if (Object.hasOwn(categoryColors, category)) {
        return categoryColors[category];
    }

    const sum = Array.from(category, (letter) => letter.charCodeAt(0)).reduce(
        (total, code) => total + code,
        0,
    );

    return ownCategoryColors[sum % ownCategoryColors.length];
}

const compact = new Intl.NumberFormat(undefined, {
    notation: 'compact',
    maximumFractionDigits: 1,
});

function Stat({
    label,
    value,
    children,
}: {
    label: string;
    value: string;
    children?: React.ReactNode;
}) {
    return (
        <Card size="sm">
            <CardContent className="flex flex-col gap-1">
                <span className="text-xs text-muted-foreground">{label}</span>
                <span className="text-2xl font-semibold tabular-nums">
                    {value}
                </span>
                {children}
            </CardContent>
        </Card>
    );
}

/** The change from last month, red when spending rose. */
function Change({ now, before }: { now: string; before: string }) {
    const delta = Number(now) - Number(before);
    const Icon = delta > 0 ? ArrowUpRight : delta < 0 ? ArrowDownRight : Minus;
    const text =
        Number(before) === 0
            ? delta === 0
                ? 'No change'
                : 'No costs last month'
            : `${delta > 0 ? '+' : ''}${Math.round((delta / Number(before)) * 100)}% vs last month`;

    return (
        <span
            className={`flex items-center gap-1 text-xs ${delta > 0 ? 'text-destructive' : 'text-muted-foreground'}`}
        >
            <Icon className="size-3.5" aria-hidden />
            {text}
        </span>
    );
}

/**
 * The month's spending at a glance: headline figures, a trend (click a bar to open that month), where the money goes
 * and what each unit carries. Display only: the server calculates every amount.
 */
export function PropertyCostDashboard({
    summary,
    currency,
    onSelectMonth,
}: {
    summary: Summary;
    currency: Currency;
    onSelectMonth: (month: string) => void;
}) {
    const [span, setSpan] = useState<'6' | '12'>('12');
    const money = (amount: string | number) =>
        formatMoney(String(amount), currency);
    const monthLabel = summary.trend.at(-1)?.label ?? summary.month;
    const trend = summary.trend.slice(-Number(span)).map((point) => ({
        month: point.month,
        label: point.label,
        recurring: Number(point.recurring),
        oneOff: Number(point.oneOff),
    }));
    const total = Number(summary.total);
    const categories = summary.categories.map((category, index) => ({
        // Chart keys go into a <style> tag, so a typed category name must not be one.
        key: `category-${index}`,
        label: category.label,
        amount: Number(category.amount),
        share:
            total > 0 ? Math.round((Number(category.amount) / total) * 100) : 0,
        fill: categoryColor(category.category),
    }));
    const categoryConfig = Object.fromEntries(
        categories.map((c) => [c.key, { label: c.label, color: c.fill }]),
    ) satisfies ChartConfig;
    const topCategory = summary.categories[0];
    const topUnit = Number(summary.units[0]?.amount ?? 0);
    const selectBar = (bar: unknown) =>
        onSelectMonth((bar as { month: string }).month);

    return (
        <section aria-label="Cost overview" className="flex flex-col gap-4">
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Stat
                    label={`Total, ${monthLabel}`}
                    value={money(summary.total)}
                >
                    <Change
                        now={summary.total}
                        before={summary.previousTotal}
                    />
                </Stat>
                <Stat label="Monthly costs" value={money(summary.recurring)} />
                <Stat label="One-off costs" value={money(summary.oneOff)} />
                <Stat
                    label="Biggest category"
                    value={topCategory?.label ?? '—'}
                >
                    {topCategory && (
                        <span className="text-xs text-muted-foreground">
                            {money(topCategory.amount)}
                        </span>
                    )}
                </Stat>
            </div>
            <div className="grid gap-4 lg:grid-cols-5">
                <Card className="lg:col-span-3">
                    <CardHeader>
                        <CardTitle>Cost trend</CardTitle>
                        <CardAction>
                            <ToggleGroup
                                variant="outline"
                                spacing={0}
                                size="sm"
                                value={[span]}
                                onValueChange={(value) =>
                                    value[0] && setSpan(value[0] as '6' | '12')
                                }
                                aria-label="Trend length"
                            >
                                <ToggleGroupItem value="6">
                                    6 months
                                </ToggleGroupItem>
                                <ToggleGroupItem value="12">
                                    12 months
                                </ToggleGroupItem>
                            </ToggleGroup>
                        </CardAction>
                    </CardHeader>
                    <CardContent>
                        <ChartContainer
                            config={trendConfig}
                            className="aspect-auto h-64 w-full"
                            role="img"
                            aria-label="Property costs by month"
                        >
                            <BarChart accessibilityLayer data={trend}>
                                <CartesianGrid vertical={false} />
                                <XAxis
                                    dataKey="label"
                                    tickLine={false}
                                    axisLine={false}
                                    tickFormatter={(label: string) =>
                                        label.split(' ')[0]
                                    }
                                />
                                <YAxis
                                    tickLine={false}
                                    axisLine={false}
                                    width={44}
                                    tickFormatter={(v: number) =>
                                        compact.format(v)
                                    }
                                />
                                <ChartTooltip
                                    cursor={false}
                                    content={
                                        <ChartTooltipContent
                                            formatter={(value, name) =>
                                                `${trendConfig[name as keyof typeof trendConfig]?.label ?? name}: ${money(Number(value))}`
                                            }
                                        />
                                    }
                                />
                                <ChartLegend content={<ChartLegendContent />} />
                                <Bar
                                    dataKey="recurring"
                                    stackId="cost"
                                    fill="var(--color-recurring)"
                                    maxBarSize={56}
                                    className="cursor-pointer"
                                    onClick={selectBar}
                                />
                                <Bar
                                    dataKey="oneOff"
                                    stackId="cost"
                                    fill="var(--color-oneOff)"
                                    radius={[4, 4, 0, 0]}
                                    maxBarSize={56}
                                    className="cursor-pointer"
                                    onClick={selectBar}
                                />
                            </BarChart>
                        </ChartContainer>
                    </CardContent>
                </Card>
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>By category, {monthLabel}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {categories.length > 0 ? (
                            <div className="flex flex-col gap-4">
                                <ChartContainer
                                    config={categoryConfig}
                                    className="mx-auto aspect-square h-44"
                                    role="img"
                                    aria-label={`Property costs by category, ${monthLabel}`}
                                >
                                    <PieChart>
                                        <ChartTooltip
                                            content={
                                                <ChartTooltipContent
                                                    hideLabel
                                                    formatter={(value, name) =>
                                                        `${categoryConfig[name as keyof typeof categoryConfig]?.label ?? name}: ${money(Number(value))}`
                                                    }
                                                />
                                            }
                                        />
                                        <Pie
                                            data={categories}
                                            dataKey="amount"
                                            nameKey="key"
                                            innerRadius={52}
                                            strokeWidth={2}
                                        >
                                            {categories.map((c) => (
                                                <Cell
                                                    key={c.key}
                                                    fill={c.fill}
                                                />
                                            ))}
                                            <Label
                                                position="center"
                                                content={({ viewBox }) =>
                                                    viewBox &&
                                                    'cx' in viewBox ? (
                                                        <text
                                                            x={viewBox.cx}
                                                            y={viewBox.cy}
                                                            textAnchor="middle"
                                                            dominantBaseline="central"
                                                            className="fill-foreground text-base font-semibold tabular-nums"
                                                        >
                                                            {compact.format(
                                                                total,
                                                            )}
                                                        </text>
                                                    ) : null
                                                }
                                            />
                                        </Pie>
                                    </PieChart>
                                </ChartContainer>
                                <ul className="flex flex-col gap-1.5 text-sm">
                                    {categories.map((c) => (
                                        <li
                                            key={c.key}
                                            className="flex items-center gap-2"
                                        >
                                            <span
                                                className="size-2.5 shrink-0 rounded-full"
                                                style={{ background: c.fill }}
                                                aria-hidden
                                            />
                                            <span className="flex-1">
                                                {c.label}
                                            </span>
                                            <span className="text-muted-foreground tabular-nums">
                                                {c.share}%
                                            </span>
                                            <span className="w-28 text-right tabular-nums">
                                                {money(c.amount)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No costs in {monthLabel}.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
            {summary.units.length > 0 && (
                <Card>
                    <CardHeader>
                        <CardTitle>By unit, {monthLabel}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul className="grid gap-x-8 gap-y-2 md:grid-cols-2">
                            {summary.units.map((unit) => (
                                <li
                                    key={unit.roomId}
                                    className="flex items-center gap-3 text-sm"
                                >
                                    <span className="w-14 shrink-0 font-medium">
                                        {unit.number}
                                    </span>
                                    <span className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                                        <span
                                            className="block h-full rounded-full bg-primary"
                                            style={{
                                                width: `${topUnit > 0 ? (Number(unit.amount) / topUnit) * 100 : 0}%`,
                                            }}
                                        />
                                    </span>
                                    <span className="w-28 text-right tabular-nums">
                                        {money(unit.amount)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            )}
        </section>
    );
}
