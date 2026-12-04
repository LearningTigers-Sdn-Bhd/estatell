import { Head, Link } from '@inertiajs/react';
import { Download, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { PaymentCard } from '@/components/pms/owner-statements/payment-card';
import { IssueDialog } from '@/components/pms/owner-statements/issue-dialog';
import {
    StatementLine,
    StatementTotals,
} from '@/components/pms/owner-statements/statement-amounts';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { index, pdf, show } from '@/routes/finance/owner-statements';

type Props = {
    statement: App.Data.OwnerStatements.OwnerStatementDetailData;
    currency: App.Data.Property.CurrencyData | null;
    statuses: Record<
        App.Enums.OwnerStatementRowStatus,
        App.Data.Shared.BadgeData
    >;
    monthLabel: string;
    revenueBaseLabel: string;
    selectedRevision: number | null;
    latestRevision: number | null;
    canManage: boolean;
    bank: App.Data.OwnerStatements.OwnerBankAccountData | null;
    payment: App.Data.OwnerStatements.OwnerPaymentData | null;
    paymentStatuses: { value: string; label: string }[];
    paymentMethods: { value: string; label: string }[];
};

export default function OwnerStatementShow({
    statement,
    currency,
    statuses,
    monthLabel,
    revenueBaseLabel,
    selectedRevision,
    latestRevision,
    canManage,
    bank,
    payment,
    paymentStatuses,
    paymentMethods,
}: Props) {
    const [showIssue, setShowIssue] = useState(false);
    const { owner, month, status, lines, differences, revisions } = statement;
    const route = { unitOwner: owner.id, month };
    const historical = selectedRevision !== latestRevision;
    const canIssue = canManage && !historical && status !== 'in_progress';

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
            <Head title={`${owner.name} · ${monthLabel}`} />
            <PageHeader
                title={owner.name}
                description={`${monthLabel} · ${revenueBaseLabel}`}
                back={{
                    href: index(undefined, { query: { month } }),
                    label: 'owner statements',
                }}
                meta={
                    historical ? (
                        <Badge variant="secondary">
                            Revision {selectedRevision} · Superseded
                        </Badge>
                    ) : (
                        <StatusBadge status={statuses[status]} />
                    )
                }
                actions={
                    <>
                        {latestRevision !== null && !historical && (
                            <a
                                href={pdf.url(route)}
                                target="_blank"
                                rel="noreferrer"
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
                            >
                                <Download data-icon="inline-start" /> Download
                                PDF
                            </a>
                        )}
                        {canIssue && (
                            <Button onClick={() => setShowIssue(true)}>
                                {statement.isDraft ? 'Issue' : 'Reissue'}
                            </Button>
                        )}
                    </>
                }
            />
            {!historical && statement.outOfDate && differences && (
                <Alert>
                    <TriangleAlert />
                    <AlertTitle>
                        Numbers have changed since this was issued
                    </AlertTitle>
                    <AlertDescription>
                        <ul className="flex flex-wrap gap-x-4 gap-y-1">
                            <li>
                                Revenue change{' '}
                                <MoneyText
                                    amount={differences.revenue}
                                    currency={currency}
                                />
                            </li>
                            <li>
                                Costs change{' '}
                                <MoneyText
                                    amount={differences.costs}
                                    currency={currency}
                                />
                            </li>
                            <li>
                                Owner amount change{' '}
                                <MoneyText
                                    amount={differences.ownerAmount}
                                    currency={currency}
                                />
                            </li>
                        </ul>
                    </AlertDescription>
                </Alert>
            )}
            <div className="grid min-w-0 items-start gap-4 lg:grid-cols-3">
                <div className="flex min-w-0 flex-col gap-4 lg:col-span-2">
                    <h2 className="text-base font-semibold">Unit breakdown</h2>
                    {lines.map((line, position) => (
                        <StatementLine
                            key={`${line.roomNumber}-${line.ownedFrom}-${position}`}
                            {...{ line, month, currency }}
                        />
                    ))}
                </div>
                <aside
                    aria-label="Statement summary"
                    className="order-first flex min-w-0 flex-col gap-4 lg:order-last"
                >
                    <StatementTotals {...{ statement, currency }} />
                    {!historical && (
                        <PaymentCard
                            unitOwner={owner.id}
                            month={month}
                            payment={payment}
                            bank={bank}
                            statuses={paymentStatuses}
                            methods={paymentMethods}
                            ownerAmount={statement.totals.ownerAmount}
                            currency={currency}
                            canManage={canManage}
                            issued={latestRevision !== null}
                        />
                    )}
                    {revisions.length > 0 && (
                        <Card>
                            <CardHeader>
                                <CardTitle>Revisions</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ul className="flex flex-col gap-3 text-sm">
                                    {revisions.map(
                                        ({ revision, issuedAt, issuedBy }) => (
                                            <li
                                                key={revision}
                                                className="flex flex-col gap-1"
                                            >
                                                <Link
                                                    href={
                                                        revision ===
                                                        latestRevision
                                                            ? show(route)
                                                            : show(route, {
                                                                  query: {
                                                                      revision,
                                                                  },
                                                              })
                                                    }
                                                    aria-current={
                                                        selectedRevision ===
                                                        revision
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    className="w-fit font-medium text-primary underline-offset-4 hover:underline"
                                                >
                                                    Revision {revision}
                                                </Link>
                                                <span className="text-muted-foreground">
                                                    <DateText date={issuedAt} />
                                                    {issuedBy &&
                                                        ` · ${issuedBy}`}
                                                </span>
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </CardContent>
                        </Card>
                    )}
                </aside>
            </div>
            {showIssue && (
                <IssueDialog
                    month={month}
                    target={{
                        unitOwner: owner.id,
                        ownerName: owner.name,
                        revision: latestRevision,
                    }}
                    onClose={() => setShowIssue(false)}
                />
            )}
        </div>
    );
}

OwnerStatementShow.layout = ({
    statement,
    selectedRevision,
    latestRevision,
}: Props) => ({
    breadcrumbs: [
        {
            title: 'Owner statements',
            href: index(undefined, { query: { month: statement.month } }),
        },
        {
            title: statement.owner.name,
            href: show(
                { unitOwner: statement.owner.id, month: statement.month },
                selectedRevision !== null && selectedRevision !== latestRevision
                    ? { query: { revision: selectedRevision } }
                    : undefined,
            ),
        },
    ],
});
