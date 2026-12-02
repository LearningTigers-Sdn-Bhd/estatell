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
        <div className="min-w-0 rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Owner</TableHead>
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
                                <TableCell>
                                    <Link
                                        href={show(route)}
                                        className="font-medium hover:underline"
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
                                    <div className="flex items-center gap-2">
                                        <StatusBadge
                                            status={statuses[row.status]}
                                        />
                                        {row.revision !== null && (
                                            <span className="text-xs text-muted-foreground">
                                                R{row.revision}
                                            </span>
                                        )}
                                    </div>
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
