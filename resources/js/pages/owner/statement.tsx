import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { ReportPaymentDialog } from '@/components/pms/owner/report-payment-dialog';
import { Button } from '@/components/ui/button';
import { MoneyText } from '@/components/pms/money-text';
import { StatementDownload } from '@/components/pms/owner/statement-download';
import { StatementUnitCard } from '@/components/pms/owner/statement-unit-card';
import { PageHeader } from '@/components/pms/page-header';
import { BankAccountList } from '@/components/pms/portal/bank-account-list';
import { PaymentPanel } from '@/components/pms/owner/payment-status';

import { statement as statementRoute, statements } from '@/routes/owner';

type Props = {
    statement: App.Data.OwnerStatements.OwnerStatementData;
    currency: App.Data.Property.CurrencyData;
    ownerProperty: App.Data.UnitOwners.OwnerSwitcherData;
    payment: App.Data.OwnerStatements.OwnerPaymentData | null;
    payTo: App.Data.Catalogues.BankAccountData[];
    canReport: boolean;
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
    payment,
    payTo,
    canReport,
}: Props) {
    const [reporting, setReporting] = useState(false);
    const { month, monthLabel, revenueBaseLabel, totals } = statement;
    const units = Map.groupBy(statement.lines, (line) => line.roomNumber);

    const dueLabel = totals.ownerAmount.startsWith('-')
        ? 'Due from you'
        : 'Amount due to you';
    const revenueRows = [
        { label: 'Total revenue', amount: totals.revenue },
        { label: 'Total costs', amount: totals.costs },
        { label: 'Revenue after costs', amount: totals.net },
        ...(statement.perUnitNet === null
            ? []
            : [
                  {
                      label: 'Per unit net revenue',
                      amount: statement.perUnitNet,
                  },
              ]),
    ];

    return (
        <div className="flex flex-1 flex-col gap-3 bg-card p-4 md:gap-5 md:bg-muted/35 md:p-8">
            <Head title={monthLabel} />
            <PageHeader
                title="Owner statement"
                back={{
                    href: statements({ property: ownerProperty.code }).url,
                    label: 'statements',
                }}
                actions={
                    <StatementDownload
                        propertyCode={ownerProperty.code}
                        month={month}
                        label={monthLabel}
                    />
                }
            />
            <article className="mx-auto w-full max-w-5xl bg-card py-3 text-card-foreground md:border md:px-10 md:py-10">
                <header className="flex flex-wrap items-end justify-between gap-5 border-b-2 border-foreground pb-6">
                    <div className="flex flex-col gap-2">
                        <p className="text-sm font-medium">
                            {statement.propertyName}
                        </p>
                        <h2 className="font-heading text-3xl font-semibold tracking-tight sm:text-4xl">
                            {monthLabel}
                        </h2>
                    </div>
                    <div className="flex flex-col gap-1 text-sm sm:text-right">
                        <p className="font-medium">{statement.ownerName}</p>
                        <p className="text-muted-foreground">
                            {statement.revised ? 'Revised on' : 'Issued on'}{' '}
                            <time
                                className="tabular-nums"
                                dateTime={statement.issuedAt}
                            >
                                {issueDate.format(new Date(statement.issuedAt))}
                            </time>
                        </p>
                    </div>
                </header>
                <section className="grid gap-6 border-b py-7 sm:grid-cols-2 sm:items-end">
                    <div className="flex flex-col gap-2">
                        <h3 className="text-sm font-medium">{dueLabel}</h3>
                        <p className="font-heading text-3xl font-semibold tracking-tight sm:text-4xl">
                            <MoneyText
                                amount={totals.ownerAmount.replace(/^-/, '')}
                                currency={currency}
                            />
                        </p>
                    </div>
                    <dl className="grid grid-cols-2 gap-x-3 gap-y-2 border-l-2 pl-4 text-sm">
                        <dt>Your revenue</dt>
                        <dd className="text-right">
                            <MoneyText
                                amount={totals.ownerRevenue}
                                currency={currency}
                            />
                        </dd>
                        <dt>Expenses you bear</dt>
                        <dd className="text-right">
                            <MoneyText
                                amount={totals.ownerCosts}
                                currency={currency}
                            />
                        </dd>
                    </dl>
                </section>
                <div className="border-b py-6">
                    <PaymentPanel
                        payment={payment}
                        ownerAmount={totals.ownerAmount}
                        propertyCode={ownerProperty.code}
                        currency={currency}
                        action={
                            canReport && (
                                <Button
                                    onClick={() => setReporting(true)}
                                    variant={
                                        payment?.status === 'reported'
                                            ? 'outline'
                                            : 'default'
                                    }
                                    className="w-fit"
                                >
                                    {payment?.status === 'reported'
                                        ? 'Update what you paid'
                                        : "I've paid"}
                                </Button>
                            )
                        }
                    />
                    {payTo.length > 0 && (
                        <section
                            aria-label="How to pay"
                            className="mt-4 flex flex-col gap-3"
                        >
                            <div>
                                <h3 className="text-sm font-medium">
                                    How to pay
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    Transfer to one of these accounts. Use your
                                    name and the month as the reference, then
                                    your operator will mark it as received.
                                </p>
                            </div>
                            <BankAccountList bankAccounts={payTo} />
                        </section>
                    )}
                </div>
                <nav
                    aria-label="Statement sections"
                    className="flex flex-wrap gap-x-4 border-b text-sm md:hidden"
                >
                    <a
                        className="inline-flex min-h-11 items-center underline underline-offset-4"
                        href="#revenue-summary"
                    >
                        Revenue
                    </a>
                    <a
                        className="inline-flex min-h-11 items-center underline underline-offset-4"
                        href="#expense-breakdown"
                    >
                        Expenses
                    </a>
                    <a
                        className="inline-flex min-h-11 items-center underline underline-offset-4"
                        href="#unit-activity"
                    >
                        Units
                    </a>
                </nav>
                <div className="grid gap-8 border-b py-7 md:grid-cols-2">
                    <section id="revenue-summary">
                        <h3 className="font-heading text-lg font-semibold">
                            Revenue summary
                        </h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {revenueBaseLabel}
                        </p>
                        <dl className="mt-4 divide-y text-sm">
                            {revenueRows.map((row) => (
                                <div
                                    key={row.label}
                                    className="flex justify-between gap-3 py-2"
                                >
                                    <dt>{row.label}</dt>
                                    <dd>
                                        <MoneyText
                                            amount={row.amount}
                                            currency={currency}
                                        />
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                    <section id="expense-breakdown">
                        <h3 className="font-heading text-lg font-semibold">
                            Expense breakdown
                        </h3>
                        <dl className="mt-4 divide-y text-sm">
                            {statement.expenses.map((expense) => (
                                <div
                                    key={expense.category}
                                    className="flex justify-between gap-3 py-2"
                                >
                                    <dt>{expense.label}</dt>
                                    <dd>
                                        <MoneyText
                                            amount={expense.amount}
                                            currency={currency}
                                        />
                                    </dd>
                                </div>
                            ))}
                            <div className="flex justify-between gap-3 py-2 font-semibold">
                                <dt>Total expenses</dt>
                                <dd>
                                    <MoneyText
                                        amount={totals.costs}
                                        currency={currency}
                                    />
                                </dd>
                            </div>
                            <div className="flex justify-between gap-3 py-2">
                                <dt>Borne by host</dt>
                                <dd>
                                    <MoneyText
                                        amount={totals.hostCosts}
                                        currency={currency}
                                    />
                                </dd>
                            </div>
                            <div className="flex justify-between gap-3 py-2">
                                <dt>Borne by you</dt>
                                <dd>
                                    <MoneyText
                                        amount={totals.ownerCosts}
                                        currency={currency}
                                    />
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>
                <section id="unit-activity" className="pt-7">
                    <div className="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                        <h3 className="font-heading text-lg font-semibold">
                            Unit activity
                        </h3>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {units.size} {units.size === 1 ? 'unit' : 'units'}
                            {statement.reservations !== null && (
                                <>
                                    {' '}
                                    · {statement.reservations}{' '}
                                    {statement.reservations === 1
                                        ? 'reservation'
                                        : 'reservations'}
                                </>
                            )}
                        </p>
                    </div>
                    {[...units].map(([roomNumber, lines]) => (
                        <StatementUnitCard
                            key={roomNumber}
                            roomNumber={roomNumber}
                            lines={lines}
                            currency={currency}
                        />
                    ))}
                </section>
            </article>
            {reporting && (
                <ReportPaymentDialog
                    propertyCode={ownerProperty.code}
                    month={month}
                    amount={totals.ownerAmount.replace(/^-/, '')}
                    payment={payment}
                    currency={currency}
                    onClose={() => setReporting(false)}
                />
            )}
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
