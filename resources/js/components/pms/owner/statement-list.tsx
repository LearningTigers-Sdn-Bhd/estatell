import { Link } from '@inertiajs/react';
import { MoneyText } from '@/components/pms/money-text';
import { StatementDownload } from '@/components/pms/owner/statement-download';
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

    return (
        <ul className="divide-y rounded-lg border">
            {statements.map((item) => (
                <li key={item.month} className="flex items-center gap-2 p-2">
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
                                amount={item.ownerAmount.replace(/^-/, '')}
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
    );
}
