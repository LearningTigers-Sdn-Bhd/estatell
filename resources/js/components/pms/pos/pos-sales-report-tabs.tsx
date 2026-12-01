import { router } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    CreditCard,
    Download,
    HeartHandshake,
    Landmark,
    Package,
    TrendingUp,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';
import { EmptyState } from '@/components/pms/empty-state';
import { formatMoney, MoneyText } from '@/components/pms/money-text';
import { StatCard } from '@/components/pms/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { verify as verifyPayment } from '@/routes/finance/pos-payments';
import { exportMethod as exportPosSales } from '@/routes/reports/pos-sales';

export type ByItemRow = {
    itemName: string;
    variantName: string;
    categoryName: string;
    quantity: string;
    gross: string;
    net: string;
    cogs: string;
    margin: string;
    marginPercent: string | null;
};

export type CogsSummary = {
    netRevenue: string;
    totalCogs: string;
    grossProfit: string;
    marginPercent: string | null;
    costedLinePercent: number;
};

export type ByPaymentMethodRow = {
    name: string;
    tenderType: string;
    tenderLabel: string;
    count: number;
    total: string;
    pendingCount: number;
    pendingTotal: string;
};

export type PendingPaymentRow = {
    id: number;
    orderId: number;
    orderNumber: string | null;
    outletName: string;
    businessDate: string | null;
    tenderLabel: string;
    amount: string;
    reference: string | null;
    paidAt: string;
};

export type ByHourRow = {
    hour: number;
    label: string;
    orders: number;
    covers: number;
    total: string;
};

export type ByStaffRow = {
    staffName: string;
    orders: number;
    total: string;
    averageOrder: string | null;
    discounts: string;
    tips: string;
    voidedOrders: number;
};

export type TipSummary = {
    totalTips: string;
    tippedOrders: number;
};

export type ByTaxRow = {
    outletName: string;
    taxCode: string;
    taxName: string;
    taxRate: string;
    lhdnTaxType: string | null;
    isInclusive: boolean;
    taxableBase: string;
    taxAmount: string;
};

const hourlyChartConfig = {
    total: { label: 'Sales', color: 'var(--chart-2)' },
} satisfies ChartConfig;

const compact = new Intl.NumberFormat('en', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

function ExportCsvLink({
    from,
    to,
    section,
    label = 'Export CSV',
}: {
    from: string;
    to: string;
    section: 'summary' | 'items' | 'payments' | 'hourly' | 'staff' | 'taxes';
    label?: string;
}) {
    return (
        <a
            href={exportPosSales.url(undefined, {
                query: { from, to, section },
            })}
            className={buttonVariants({ variant: 'outline', size: 'sm' })}
        >
            <Download data-icon="inline-start" aria-hidden="true" />
            {label}
        </a>
    );
}

export function PosItemsCogsPanel({
    filters,
    byItem,
    cogsSummary,
    currency,
}: {
    filters: { from: string; to: string };
    byItem: ByItemRow[];
    cogsSummary: CogsSummary;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const currencyCode = currency?.code ?? 'MYR';

    return (
        <div className="flex flex-col gap-4">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    icon={Package}
                    label="Net item revenue"
                    value={
                        <MoneyText
                            amount={cogsSummary.netRevenue}
                            currency={currency}
                        />
                    }
                    hint="Before service charge and tax"
                />
                <StatCard
                    icon={Package}
                    label="Recipe COGS"
                    value={
                        <MoneyText
                            amount={cogsSummary.totalCogs}
                            currency={currency}
                        />
                    }
                    hint={`${cogsSummary.costedLinePercent}% of lines have recipe costs`}
                />
                <StatCard
                    icon={TrendingUp}
                    label="Gross profit"
                    value={
                        <MoneyText
                            amount={cogsSummary.grossProfit}
                            currency={currency}
                        />
                    }
                    hint="Net revenue minus COGS"
                />
                <StatCard
                    icon={TrendingUp}
                    label="Gross margin"
                    value={
                        cogsSummary.marginPercent === null
                            ? '–'
                            : `${cogsSummary.marginPercent}%`
                    }
                    hint="Across all settled lines"
                />
            </div>

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle>Item sales &amp; gross margin</CardTitle>
                        <CardDescription>
                            Ranked by net sales ({currencyCode}) with recipe
                            cost and margin per item variant.
                        </CardDescription>
                    </div>
                    <ExportCsvLink
                        from={filters.from}
                        to={filters.to}
                        section="items"
                    />
                </CardHeader>
                <CardContent>
                    {byItem.length === 0 ? (
                        <EmptyState
                            icon={Package}
                            title="No item sales in this range"
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Item</TableHead>
                                    <TableHead>Category</TableHead>
                                    <TableHead className="text-right">
                                        Qty
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Net ({currencyCode})
                                    </TableHead>
                                    <TableHead className="text-right">
                                        COGS
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Margin
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Margin %
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {byItem.map((row) => (
                                    <TableRow
                                        key={`${row.itemName}-${row.variantName}-${row.categoryName}`}
                                    >
                                        <TableCell className="font-medium">
                                            {row.itemName}
                                            {row.variantName !== '' &&
                                                row.variantName !==
                                                    'Regular' && (
                                                    <span className="text-muted-foreground">
                                                        {' '}
                                                        · {row.variantName}
                                                    </span>
                                                )}
                                        </TableCell>
                                        <TableCell>
                                            {row.categoryName}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.quantity}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <MoneyText
                                                amount={row.net}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <MoneyText
                                                amount={row.cogs}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right font-medium">
                                            <MoneyText
                                                amount={row.margin}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.marginPercent === null
                                                ? '–'
                                                : `${row.marginPercent}%`}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

export function PosPaymentsTaxPanel({
    filters,
    byPaymentMethod,
    pendingPayments,
    byTax,
    currency,
}: {
    filters: { from: string; to: string };
    byPaymentMethod: ByPaymentMethodRow[];
    pendingPayments: PendingPaymentRow[];
    byTax: ByTaxRow[];
    currency: App.Data.Property.CurrencyData | null;
}) {
    const currencyCode = currency?.code ?? 'MYR';
    const [verifyingId, setVerifyingId] = useState<number | null>(null);

    function markVerified(paymentId: number) {
        router.post(
            verifyPayment.url({ payment: paymentId }),
            {},
            {
                preserveScroll: true,
                onStart: () => setVerifyingId(paymentId),
                onFinish: () => setVerifyingId(null),
            },
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <Card>
                <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle>Collections by payment method</CardTitle>
                        <CardDescription>
                            Captured tenders net of refunds ({currencyCode}),
                            including pending verification counts.
                        </CardDescription>
                    </div>
                    <ExportCsvLink
                        from={filters.from}
                        to={filters.to}
                        section="payments"
                    />
                </CardHeader>
                <CardContent>
                    {byPaymentMethod.length === 0 ? (
                        <EmptyState
                            icon={CreditCard}
                            title="No captured payments in this range"
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Payment method</TableHead>
                                    <TableHead>Tender</TableHead>
                                    <TableHead className="text-right">
                                        Transactions
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Pending verification
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Net total ({currencyCode})
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {byPaymentMethod.map((row) => (
                                    <TableRow
                                        key={`${row.tenderType}-${row.name}`}
                                    >
                                        <TableCell className="font-medium">
                                            {row.name}
                                        </TableCell>
                                        <TableCell>{row.tenderLabel}</TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.count}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.pendingCount > 0 ? (
                                                <Badge
                                                    variant="secondary"
                                                    className="bg-warning/10 text-warning-text"
                                                >
                                                    {row.pendingCount} ·{' '}
                                                    {formatMoney(
                                                        row.pendingTotal,
                                                        currency,
                                                    )}
                                                </Badge>
                                            ) : (
                                                '–'
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right font-medium">
                                            <MoneyText
                                                amount={row.total}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>

            {pendingPayments.length > 0 && (
                <Card>
                    <CardHeader>
                        <CardTitle>Payments awaiting verification</CardTitle>
                        <CardDescription>
                            Offline static DuitNow QR transfers or unverified QR
                            tenders. Reconcile against your bank statement and
                            mark verified.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Receipt</TableHead>
                                    <TableHead>Outlet</TableHead>
                                    <TableHead>Tender</TableHead>
                                    <TableHead>Reference</TableHead>
                                    <TableHead className="text-right">
                                        Amount ({currencyCode})
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Action
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {pendingPayments.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-medium tabular-nums">
                                            {row.orderNumber ??
                                                `#${row.orderId}`}
                                        </TableCell>
                                        <TableCell>{row.outletName}</TableCell>
                                        <TableCell>{row.tenderLabel}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {row.reference ?? '–'}
                                        </TableCell>
                                        <TableCell className="text-right font-medium">
                                            <MoneyText
                                                amount={row.amount}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    verifyingId === row.id
                                                }
                                                focusableWhenDisabled
                                                onClick={() =>
                                                    markVerified(row.id)
                                                }
                                            >
                                                {verifyingId === row.id ? (
                                                    <Spinner data-icon="inline-start" />
                                                ) : (
                                                    <CheckCircle2
                                                        data-icon="inline-start"
                                                        aria-hidden="true"
                                                    />
                                                )}
                                                Mark verified
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle>SST &amp; tax summary (RMCD)</CardTitle>
                        <CardDescription>
                            Taxable base and collected tax by outlet, tax code,
                            and LHDN tax type for bi-monthly SST-02 filing.
                        </CardDescription>
                    </div>
                    <ExportCsvLink
                        from={filters.from}
                        to={filters.to}
                        section="taxes"
                    />
                </CardHeader>
                <CardContent>
                    {byTax.length === 0 ? (
                        <EmptyState
                            icon={Landmark}
                            title="No tax lines in this range"
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Outlet</TableHead>
                                    <TableHead>Tax</TableHead>
                                    <TableHead>LHDN type</TableHead>
                                    <TableHead className="text-right">
                                        Rate
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Taxable base ({currencyCode})
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Tax ({currencyCode})
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {byTax.map((row) => (
                                    <TableRow
                                        key={`${row.outletName}-${row.taxCode}-${row.taxRate}-${row.isInclusive}`}
                                    >
                                        <TableCell className="font-medium">
                                            {row.outletName}
                                        </TableCell>
                                        <TableCell>
                                            {row.taxName}{' '}
                                            <span className="text-xs text-muted-foreground">
                                                ({row.taxCode}
                                                {row.isInclusive
                                                    ? ' · inclusive'
                                                    : ''}
                                                )
                                            </span>
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {row.lhdnTaxType ?? '–'}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.taxRate}%
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <MoneyText
                                                amount={row.taxableBase}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right font-medium">
                                            <MoneyText
                                                amount={row.taxAmount}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

export function PosHourlyStaffPanel({
    filters,
    byHour,
    byStaff,
    tipSummary,
    currency,
}: {
    filters: { from: string; to: string };
    byHour: ByHourRow[];
    byStaff: ByStaffRow[];
    tipSummary: TipSummary;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const currencyCode = currency?.code ?? 'MYR';
    const hasHourlySales = byHour.some(
        (bucket) => bucket.orders > 0 || Number(bucket.total) !== 0,
    );
    const chartData = byHour.map((bucket) => ({
        ...bucket,
        total: Number(bucket.total),
    }));

    return (
        <div className="flex flex-col gap-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <StatCard
                    icon={HeartHandshake}
                    label="Tips & gratuity"
                    value={
                        <MoneyText
                            amount={tipSummary.totalTips}
                            currency={currency}
                        />
                    }
                    hint="Tracked separately from SST and service charge"
                />
                <StatCard
                    icon={Users}
                    label="Tipped checks"
                    value={tipSummary.tippedOrders}
                    hint="Settled orders with voluntary gratuity"
                />
            </div>
            <Card>
                <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle>Hourly peak sales</CardTitle>
                        <CardDescription>
                            Settled sales, orders, and covers across local hours
                            of the day.
                        </CardDescription>
                    </div>
                    <ExportCsvLink
                        from={filters.from}
                        to={filters.to}
                        section="hourly"
                    />
                </CardHeader>
                <CardContent>
                    {!hasHourlySales ? (
                        <EmptyState
                            icon={Clock}
                            title="No hourly sales in this range"
                        />
                    ) : (
                        <ChartContainer
                            config={hourlyChartConfig}
                            className="aspect-auto h-64 w-full"
                            role="img"
                            aria-label="Sales by hour of day"
                        >
                            <BarChart
                                accessibilityLayer
                                data={chartData}
                                margin={{
                                    top: 8,
                                    right: 8,
                                    left: 0,
                                    bottom: 0,
                                }}
                            >
                                <CartesianGrid vertical={false} />
                                <XAxis
                                    dataKey="label"
                                    tickLine={false}
                                    axisLine={false}
                                    tickMargin={8}
                                    interval={1}
                                />
                                <YAxis
                                    tickLine={false}
                                    axisLine={false}
                                    width={48}
                                    tickFormatter={(value: number) =>
                                        compact.format(value)
                                    }
                                />
                                <ChartTooltip
                                    content={
                                        <ChartTooltipContent
                                            formatter={(value, _, item) => (
                                                <span className="tabular-nums">
                                                    {formatMoney(
                                                        String(value),
                                                        currency,
                                                    )}{' '}
                                                    · {item.payload.orders}{' '}
                                                    orders ·{' '}
                                                    {item.payload.covers} covers
                                                </span>
                                            )}
                                        />
                                    }
                                />
                                <Bar
                                    dataKey="total"
                                    fill="var(--color-total)"
                                    radius={[4, 4, 0, 0]}
                                    maxBarSize={24}
                                />
                            </BarChart>
                        </ChartContainer>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle>Staff performance</CardTitle>
                        <CardDescription>
                            Settled checks, average bill, discounts, and voided
                            orders by cashier.
                        </CardDescription>
                    </div>
                    <ExportCsvLink
                        from={filters.from}
                        to={filters.to}
                        section="staff"
                    />
                </CardHeader>
                <CardContent>
                    {byStaff.length === 0 ? (
                        <EmptyState
                            icon={Users}
                            title="No staff orders in this range"
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Staff</TableHead>
                                    <TableHead className="text-right">
                                        Orders
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Total sales ({currencyCode})
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Avg order
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Discounts
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Tips
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Voided orders
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {byStaff.map((row) => (
                                    <TableRow key={row.staffName}>
                                        <TableCell className="font-medium">
                                            {row.staffName}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.orders}
                                        </TableCell>
                                        <TableCell className="text-right font-medium">
                                            <MoneyText
                                                amount={row.total}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {row.averageOrder === null ? (
                                                '–'
                                            ) : (
                                                <MoneyText
                                                    amount={row.averageOrder}
                                                    currency={currency}
                                                    plain
                                                />
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <MoneyText
                                                amount={row.discounts}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <MoneyText
                                                amount={row.tips}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.voidedOrders}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
