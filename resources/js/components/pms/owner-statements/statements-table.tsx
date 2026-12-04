import { Link } from '@inertiajs/react';
import { Ellipsis } from 'lucide-react';
import { MoneyText } from '@/components/pms/money-text';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { pdf, show } from '@/routes/finance/owner-statements';

type Row = App.Data.OwnerStatements.OwnerStatementRowData;
type Currency = App.Data.Property.CurrencyData;
type Status = App.Enums.OwnerStatementRowStatus;

export function StatementsTable({
    rows,
    month,
    currency,
    statuses,
    canManage,
    onIssue,
}: {
    rows: Row[];
    month: string;
    currency: Currency | null;
    statuses: Record<Status, App.Data.Shared.BadgeData>;
    canManage: boolean;
    onIssue: (row: Row) => void;
}) {
    const currencyLabel = currency ? ` (${currency.code})` : '';

    return (
        <div className="min-w-0 overflow-hidden rounded-xl border bg-card">
            <header className="flex items-baseline gap-2 px-4 py-4">
                <h2 className="text-base font-semibold">Statements by owner</h2>
                <span className="text-sm text-muted-foreground">
                    {rows.length}
                </span>
            </header>
            <Table>
                <TableHeader className="border-t bg-muted/50">
                    <TableRow>
                        <TableHead className="ps-4">Owner</TableHead>
                        <TableHead>Units</TableHead>
                        <TableHead className="text-right">
                            Revenue{currencyLabel}
                        </TableHead>
                        <TableHead className="text-right">
                            Costs{currencyLabel}
                        </TableHead>
                        <TableHead className="text-right">
                            Owner amount{currencyLabel}
                        </TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>Payment</TableHead>
                        <TableHead>Revision</TableHead>
                        <TableHead>
                            <span className="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map((row) => {
                        const route = { month, unitOwner: row.unitOwnerId };

                        return (
                            <TableRow key={row.unitOwnerId}>
                                <TableCell className="py-4 ps-4">
                                    <Link
                                        href={show(route)}
                                        className="font-semibold text-primary hover:underline"
                                    >
                                        {row.ownerName}
                                    </Link>
                                </TableCell>
                                <TableCell>{row.units.join(', ')}</TableCell>
                                <TableCell className="text-right">
                                    <MoneyText
                                        amount={row.revenue}
                                        currency={currency}
                                        plain
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <MoneyText
                                        amount={row.costs}
                                        currency={currency}
                                        plain
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <MoneyText
                                        amount={row.ownerAmount}
                                        currency={currency}
                                        plain
                                    />
                                </TableCell>
                                <TableCell>
                                    <StatusBadge
                                        status={statuses[row.status]}
                                    />
                                </TableCell>
                                <TableCell>
                                    {row.payment === null ? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    ) : (
                                        <StatusBadge status={row.payment} />
                                    )}
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {row.revision === null
                                        ? '—'
                                        : `Revision ${row.revision}`}
                                </TableCell>
                                <TableCell className="text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger
                                            render={
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Actions for ${row.ownerName}`}
                                                />
                                            }
                                        >
                                            <Ellipsis />
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                render={
                                                    <Link href={show(route)} />
                                                }
                                            >
                                                View
                                            </DropdownMenuItem>
                                            {canManage &&
                                                row.status !==
                                                    'in_progress' && (
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            onIssue(row)
                                                        }
                                                    >
                                                        {row.revision === null
                                                            ? 'Issue'
                                                            : 'Reissue'}
                                                    </DropdownMenuItem>
                                                )}
                                            {row.revision !== null && (
                                                <DropdownMenuItem
                                                    nativeButton={false}
                                                    render={
                                                        <a
                                                            href={pdf.url(
                                                                route,
                                                            )}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                        />
                                                    }
                                                >
                                                    Download PDF
                                                </DropdownMenuItem>
                                            )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </div>
    );
}
