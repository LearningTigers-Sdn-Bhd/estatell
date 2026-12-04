import { Link } from '@inertiajs/react';
import { FileText, ArrowRight } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import { MoneyText } from '@/components/pms/money-text';
import { StatementDownload } from '@/components/pms/owner/statement-download';
import {
    paymentBadge,
    paymentHint,
} from '@/components/pms/owner/payment-status';
import { StatusBadge } from '@/components/pms/status-badge';
import { Empty, EmptyDescription, EmptyHeader } from '@/components/ui/empty';
import { statement } from '@/routes/owner';

export function StatementList({
    statements,
    propertyCode,
    currency,
}: {
    statements: App.Data.OwnerStatements.OwnerStatementItemData[];
    propertyCode: string;
    currency: App.Data.Property.CurrencyData | null;
}) {
    if (statements.length === 0) {
        return (
            <Empty className="border">
                <EmptyHeader>
                    <EmptyDescription>
                        Your statements will appear here after your operator
                        issues the first one.
                    </EmptyDescription>
                </EmptyHeader>
            </Empty>
        );
    }

    const [latest, ...history] = statements;
    return (
        <section className="flex flex-col gap-4">
            <div className="flex flex-wrap items-end justify-between gap-5 border-y-2 border-foreground py-6">
                <div className="flex flex-col gap-2">
                    <h2 className="flex items-center gap-2 text-sm font-medium">
                        <FileText className="size-4" aria-hidden />
                        Latest statement · {latest.label}
                    </h2>
                    <p className="font-heading text-3xl font-semibold tabular-nums">
                        <MoneyText
                            amount={latest.ownerAmount.replace(/^-/, '')}
                            currency={currency}
                        />
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {latest.ownerAmount.startsWith('-')
                            ? 'Due from you'
                            : 'Amount due to you'}
                    </p>
                    {latest.units.length > 0 && (
                        <p className="text-sm">{latest.units.join(', ')}</p>
                    )}
                    <div className="mt-1 flex flex-wrap items-center gap-2">
                        <StatusBadge
                            status={paymentBadge(
                                latest.payment,
                                latest.ownerAmount,
                            )}
                            size="lg"
                        />
                        <span className="text-sm text-muted-foreground">
                            {paymentHint(latest.payment, latest.ownerAmount)}
                        </span>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href={statement({
                            property: propertyCode,
                            month: latest.month,
                        })}
                        className={buttonVariants({
                            className: 'max-md:min-h-11',
                        })}
                    >
                        View statement <ArrowRight data-icon="inline-end" />
                    </Link>
                    <StatementDownload
                        propertyCode={propertyCode}
                        month={latest.month}
                        label={latest.label}
                    />
                </div>
            </div>
            {history.length > 0 && (
                <>
                    <h2 className="font-heading text-lg font-semibold">
                        Previous statements
                    </h2>
                    <ul className="divide-y border-y">
                        {history.map((item) => (
                            <li
                                key={item.month}
                                className="flex items-center gap-2 p-2"
                            >
                                <Link
                                    href={statement({
                                        property: propertyCode,
                                        month: item.month,
                                    })}
                                    className="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-md px-2 py-2 text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <span className="flex min-w-0 flex-col gap-1">
                                        <time
                                            dateTime={item.month}
                                            className="font-medium tabular-nums"
                                        >
                                            {item.label}
                                        </time>
                                        {item.units.length > 0 && (
                                            <span className="break-words text-muted-foreground">
                                                {item.units.join(', ')}
                                            </span>
                                        )}
                                    </span>
                                    <span className="flex flex-wrap items-center gap-2 font-medium">
                                        <StatusBadge
                                            status={paymentBadge(
                                                item.payment,
                                                item.ownerAmount,
                                            )}
                                        />
                                        {item.ownerAmount.startsWith('-') && (
                                            <StatusBadge
                                                status={{
                                                    value: 'due_from_owner',
                                                    label: 'Due from owner',
                                                    tone: 'warning',
                                                }}
                                                dot={false}
                                            />
                                        )}
                                        <MoneyText
                                            amount={item.ownerAmount.replace(
                                                /^-/,
                                                '',
                                            )}
                                            currency={currency}
                                        />
                                    </span>
                                </Link>
                                <StatementDownload
                                    propertyCode={propertyCode}
                                    month={item.month}
                                    label={item.label}
                                    compact
                                />
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </section>
    );
}
