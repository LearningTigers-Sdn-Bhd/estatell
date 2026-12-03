import { Head, Link, router } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { MoneyText } from '@/components/pms/money-text';
import { IssueDialog } from '@/components/pms/owner-statements/issue-dialog';
import { StatementsTable } from '@/components/pms/owner-statements/statements-table';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/finance/owner-statements';
import { index as propertyCosts } from '@/routes/finance/property-costs';
import { index as unitOwners } from '@/routes/settings/unit-owners';

type Row = App.Data.OwnerStatements.OwnerStatementRowData;
type Props = {
    month: string;
    defaultMonth: string;
    months: App.Data.OwnerStatements.MonthOptionData[];
    rows: Row[];
    totals: App.Data.OwnerStatements.OwnerStatementTotalsData;
    currency: App.Data.Property.CurrencyData | null;
    statuses: Record<
        App.Enums.OwnerStatementRowStatus,
        App.Data.Shared.BadgeData
    >;
    canManage: boolean;
    canViewSettings: boolean;
    unconfirmedNights: number;
    costCount: number;
};

export default function OwnerStatementsIndex({
    month,
    defaultMonth,
    months,
    rows,
    totals,
    currency,
    statuses,
    canManage,
    canViewSettings,
    unconfirmedNights,
    costCount,
}: Props) {
    const [issuing, setIssuing] = useState<Row | 'all' | null>(null);
    const current = months.find((option) => option.value === month)?.inProgress;
    const newCount = rows.filter((row) => row.status === 'not_issued').length;
    const revisionCount = rows.filter(
        (row) => row.status === 'out_of_date',
    ).length;
    const summary = [
        { label: 'Revenue', amount: totals.revenue },
        { label: 'Costs', amount: totals.costs },
        { label: 'Owner amount', amount: totals.ownerAmount },
        { label: 'Operator amount', amount: totals.operatorAmount },
    ];

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
            <Head title="Owner statements" />
            <PageHeader
                title="Owner statements"
                description="Monthly revenue, costs and balances by unit owner."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            items={months}
                            value={month}
                            onValueChange={(value) => {
                                if (value !== null)
                                    router.get(
                                        index.url(undefined, {
                                            query:
                                                value === defaultMonth
                                                    ? {}
                                                    : { month: value },
                                        }),
                                    );
                            }}
                        >
                            <SelectTrigger aria-label="Statement month">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent alignItemWithTrigger={false}>
                                <SelectGroup>
                                    {months.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                            {option.inProgress && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · In progress
                                                </span>
                                            )}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                        {current && (
                            <StatusBadge status={statuses.in_progress} />
                        )}
                        {canManage &&
                            !current &&
                            (newCount > 0 || revisionCount > 0) && (
                                <Button onClick={() => setIssuing('all')}>
                                    Issue all
                                </Button>
                            )}
                    </div>
                }
            />
            <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-xl border bg-border lg:grid-cols-4">
                {summary.map(({ label, amount }) => (
                    <div
                        key={label}
                        className="flex min-w-0 flex-col gap-2 bg-card p-4 sm:p-5"
                    >
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-lg font-semibold tracking-tight tabular-nums sm:text-xl">
                            <MoneyText amount={amount} currency={currency} />
                        </dd>
                    </div>
                ))}
            </dl>
            {costCount === 0 && (
                <p className="text-sm text-muted-foreground">
                    No property costs recorded for this month.{' '}
                    <Link href={propertyCosts()} className="underline">
                        Property costs
                    </Link>
                </p>
            )}
            {unconfirmedNights > 0 && (
                <Alert>
                    <AlertDescription>
                        {unconfirmedNights === 1
                            ? '1 night is'
                            : `${unconfirmedNights} nights are`}{' '}
                        still Confirmed. Check them in or mark them no-show
                        first.
                    </AlertDescription>
                </Alert>
            )}
            {rows.length > 0 ? (
                <StatementsTable
                    {...{ rows, month, currency, statuses, canManage }}
                    onIssue={setIssuing}
                />
            ) : (
                <EmptyState
                    icon={Users}
                    title="Add unit owners and assign their units first."
                    action={
                        canViewSettings && (
                            <Link
                                href={unitOwners()}
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
                            >
                                Unit owners
                            </Link>
                        )
                    }
                />
            )}
            {issuing && (
                <IssueDialog
                    month={month}
                    target={
                        issuing === 'all'
                            ? { newCount, revisionCount }
                            : {
                                  unitOwner: issuing.unitOwnerId,
                                  ownerName: issuing.ownerName,
                                  revision: issuing.revision,
                              }
                    }
                    onClose={() => setIssuing(null)}
                />
            )}
        </div>
    );
}

OwnerStatementsIndex.layout = ({ month }: Props) => ({
    breadcrumbs: [
        {
            title: 'Owner statements',
            href: index(undefined, { query: { month } }),
        },
    ],
});
