import { Head } from '@inertiajs/react';
import { Fragment } from 'react';
import { MoneyText } from '@/components/pms/money-text';
import { StatementDownload } from '@/components/pms/owner/statement-download';
import { StatementUnitCard } from '@/components/pms/owner/statement-unit-card';
import { PageHeader } from '@/components/pms/page-header';
import {
    Card,
    CardContent,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { statement as statementRoute, statements } from '@/routes/owner';

type Props = {
    statement: App.Data.OwnerStatements.OwnerStatementData;
    currency: App.Data.Property.CurrencyData;
    ownerProperty: App.Data.UnitOwners.OwnerSwitcherData;
};

const issueDate = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

export default function OwnerStatement({
    statement,
    currency,
    ownerProperty,
}: Props) {
    const { month, monthLabel, revenueBaseLabel, totals } = statement;
    const units = Map.groupBy(statement.lines, (line) => line.roomNumber);

    return (
        <div className="flex flex-1 flex-col gap-4 p-4">
            <Head title={monthLabel} />
            <PageHeader
                title={monthLabel}
                description={`${statement.ownerName} · ${statement.propertyName}`}
                meta={
                    <span className="text-sm text-muted-foreground">
                        Revenue{' '}
                        {revenueBaseLabel.charAt(0).toLowerCase() +
                            revenueBaseLabel.slice(1)}
                    </span>
                }
                actions={
                    <StatementDownload
                        propertyCode={ownerProperty.code}
                        month={month}
                        label={monthLabel}
                    />
                }
            />
            {statement.revised && (
                <p className="text-sm text-muted-foreground tabular-nums">
                    Revised on{' '}
                    <time dateTime={statement.issuedAt}>
                        {issueDate.format(new Date(statement.issuedAt))}
                    </time>
                    .
                </p>
            )}

            {[...units].map(([roomNumber, lines]) => (
                <StatementUnitCard
                    key={roomNumber}
                    roomNumber={roomNumber}
                    lines={lines}
                    currency={currency}
                />
            ))}

            <Card>
                <CardHeader>
                    <CardTitle>
                        Expenses of {units.size}{' '}
                        {units.size === 1 ? 'unit' : 'units'}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <dl className="grid grid-cols-2 gap-x-4 gap-y-2">
                        {statement.expenses.map((expense) => (
                            <Fragment key={expense.category}>
                                <dt>{expense.label}</dt>
                                <dd className="text-right">
                                    <MoneyText
                                        amount={expense.amount}
                                        currency={currency}
                                    />
                                </dd>
                            </Fragment>
                        ))}
                        <dt className="border-t pt-2 font-medium">
                            Total expenses
                        </dt>
                        <dd className="border-t pt-2 text-right font-medium">
                            <MoneyText
                                amount={totals.costs}
                                currency={currency}
                            />
                        </dd>
                        <dt className="text-sm text-muted-foreground">
                            Borne by host
                        </dt>
                        <dd className="text-right text-sm text-muted-foreground">
                            <MoneyText
                                amount={totals.hostCosts}
                                currency={currency}
                            />
                        </dd>
                        <dt className="text-sm text-muted-foreground">
                            Borne by you
                        </dt>
                        <dd className="text-right text-sm text-muted-foreground">
                            <MoneyText
                                amount={totals.ownerCosts}
                                currency={currency}
                            />
                        </dd>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardContent>
                    <dl className="grid grid-cols-2 gap-x-4 gap-y-2">
                        {statement.reservations !== null && (
                            <>
                                <dt>Total reservations</dt>
                                <dd className="text-right tabular-nums">
                                    {statement.reservations}
                                </dd>
                            </>
                        )}
                        <dt>Total revenue</dt>
                        <dd className="text-right">
                            <MoneyText
                                amount={totals.revenue}
                                currency={currency}
                            />
                        </dd>
                        <dt>Total costs</dt>
                        <dd className="text-right">
                            <MoneyText
                                amount={totals.costs}
                                currency={currency}
                            />
                        </dd>
                        <dt>Revenue after costs</dt>
                        <dd className="text-right">
                            <MoneyText
                                amount={totals.net}
                                currency={currency}
                            />
                        </dd>
                        <dt>Your revenue</dt>
                        <dd className="text-right">
                            <MoneyText
                                amount={totals.ownerRevenue}
                                currency={currency}
                            />
                        </dd>
                        <dt className="text-destructive">Expenses you bear</dt>
                        <dd className="text-right text-destructive">
                            <MoneyText
                                amount={totals.ownerCosts}
                                currency={currency}
                            />
                        </dd>
                        {statement.perUnitNet !== null && (
                            <>
                                <dt>Per unit net revenue</dt>
                                <dd className="text-right">
                                    <MoneyText
                                        amount={statement.perUnitNet}
                                        currency={currency}
                                    />
                                </dd>
                            </>
                        )}
                    </dl>
                </CardContent>
                <CardFooter className="flex-wrap justify-between gap-x-4 gap-y-2 font-semibold">
                    <span>
                        {totals.ownerAmount.startsWith('-')
                            ? 'Due from you'
                            : 'Amount due to you'}
                    </span>
                    <span className="font-heading text-2xl">
                        <MoneyText
                            amount={totals.ownerAmount.replace(/^-/, '')}
                            currency={currency}
                        />
                    </span>
                </CardFooter>
            </Card>
        </div>
    );
}

OwnerStatement.layout = ({ ownerProperty, statement }: Props) => ({
    breadcrumbs: [
        {
            title: 'Statements',
            href: statements({ property: ownerProperty.code }),
        },
        {
            title: statement.monthLabel,
            href: statementRoute({
                property: ownerProperty.code,
                month: statement.month,
            }),
        },
    ],
});
