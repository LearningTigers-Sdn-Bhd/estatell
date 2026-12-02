import type { ReactNode } from 'react';
import { formatDate } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';

type Line = App.Data.OwnerStatements.OwnerStatementLineData;
type Detail = App.Data.OwnerStatements.OwnerStatementDetailData;
type Currency = App.Data.Property.CurrencyData;

function AmountRow({
    label,
    value,
    strong = false,
}: {
    label: string;
    value: ReactNode;
    strong?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex items-baseline justify-between gap-3',
                strong && 'border-t pt-2 font-semibold',
            )}
        >
            <dt className="min-w-0 wrap-break-word">{label}</dt>
            <dd className="shrink-0 text-right">{value}</dd>
        </div>
    );
}

function OwnerAmount({
    amount,
    currency,
    share,
}: {
    amount: string;
    currency: Currency | null;
    share?: string;
}) {
    const label = amount.startsWith('-') ? 'Due from owner' : 'Owner amount';

    return (
        <AmountRow
            label={share === undefined ? label : `${label} (${share}%)`}
            value={
                <MoneyText
                    amount={amount.replace(/^-/, '')}
                    currency={currency}
                />
            }
            strong
        />
    );
}

export function StatementLine({
    line,
    month,
    currency,
}: {
    line: Line;
    month: string;
    currency: Currency | null;
}) {
    const money = (amount: string) => (
        <MoneyText amount={amount} currency={currency} />
    );
    const [year, monthNumber] = month.split('-').map(Number);
    const lastDay = new Date(year, monthNumber, 0).getDate();
    const partial =
        line.ownedFrom !== `${month}-01` ||
        line.ownedTo !== `${month}-${lastDay}`;
    const operatorShare = new Intl.NumberFormat(undefined, {
        maximumFractionDigits: 2,
    }).format(100 - Number(line.sharePercent));

    return (
        <Card>
            <CardHeader>
                <CardTitle>
                    {line.roomNumber} · {line.roomTypeName}
                </CardTitle>
                {partial && (
                    <CardDescription>
                        {formatDate(line.ownedFrom)} –{' '}
                        {formatDate(line.ownedTo)}
                    </CardDescription>
                )}
            </CardHeader>
            <CardContent>
                <dl className="flex flex-col gap-2 text-sm">
                    <AmountRow
                        label="Nights"
                        value={
                            <span className="tabular-nums">{line.nights}</span>
                        }
                    />
                    <AmountRow label="Revenue" value={money(line.revenue)} />
                    {line.costs.map((cost, position) => (
                        <AmountRow
                            key={`${cost.name}-${position}`}
                            label={cost.name}
                            value={money(cost.amount)}
                        />
                    ))}
                    <AmountRow
                        label="Costs"
                        value={money(line.costsTotal)}
                        strong={line.costs.length > 0}
                    />
                    <AmountRow label="Distributable" value={money(line.net)} />
                    <OwnerAmount
                        amount={line.ownerAmount}
                        currency={currency}
                        share={line.sharePercent}
                    />
                    <AmountRow
                        label={`Operator amount (${operatorShare}%)`}
                        value={money(line.operatorAmount)}
                    />
                </dl>
            </CardContent>
        </Card>
    );
}

export function StatementTotals({
    statement,
    currency,
}: {
    statement: Detail;
    currency: Currency | null;
}) {
    const { totals, operatorAmount } = statement;
    const money = (amount: string) => (
        <MoneyText amount={amount} currency={currency} />
    );

    return (
        <Card>
            <CardHeader>
                <CardTitle>Totals</CardTitle>
            </CardHeader>
            <CardContent>
                <dl className="flex flex-col gap-2 text-sm">
                    <AmountRow label="Revenue" value={money(totals.revenue)} />
                    <AmountRow label="Costs" value={money(totals.costs)} />
                    <AmountRow
                        label="Distributable"
                        value={money(totals.net)}
                    />
                    <OwnerAmount
                        amount={totals.ownerAmount}
                        currency={currency}
                    />
                    <AmountRow
                        label="Operator amount"
                        value={money(operatorAmount)}
                    />
                </dl>
            </CardContent>
        </Card>
    );
}
