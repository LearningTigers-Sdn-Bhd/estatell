import { MoreHorizontal } from 'lucide-react';
import { MoneyText } from '@/components/pms/money-text';
import { Badge } from '@/components/ui/badge';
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
import type { CostOptions } from './property-cost-form';

type Cost = App.Data.OwnerStatements.PropertyCostRowData;
type Currency = App.Data.Property.CurrencyData;

export type CostAction = 'edit' | 'stop' | 'archive';

const monthFormat = new Intl.DateTimeFormat('en-GB', {
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

function formatMonth(date: string) {
    return monthFormat.format(new Date(`${date.slice(0, 7)}-01T00:00:00Z`));
}

export function PropertyCostTable({
    costs,
    currency,
    options,
    onAction,
}: {
    costs: Cost[];
    currency: Currency | null;
    options: CostOptions;
    onAction?: (action: CostAction, cost: Cost) => void;
}) {
    return (
        <div className="rounded-lg border">
            <Table className="tabular-nums">
                <TableHeader>
                    <TableRow>
                        <TableHead scope="col">Name</TableHead>
                        <TableHead scope="col" className="hidden lg:table-cell">
                            Category
                        </TableHead>
                        <TableHead scope="col" className="text-right">
                            {currency ? `Amount (${currency.code})` : 'Amount'}
                        </TableHead>
                        <TableHead scope="col" className="hidden lg:table-cell">
                            Repeats
                        </TableHead>
                        <TableHead scope="col" className="hidden lg:table-cell">
                            Covers
                        </TableHead>
                        <TableHead scope="col" className="hidden lg:table-cell">
                            Allocation
                        </TableHead>
                        {onAction && (
                            <TableHead scope="col" className="w-10">
                                <span className="sr-only">Actions</span>
                            </TableHead>
                        )}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {costs.map((cost) => {
                        const category =
                            options.categories.find(
                                ({ value }) => value === cost.category,
                            )?.label ?? cost.category;
                        const allocation = options.allocations.find(
                            ({ value }) => value === cost.allocation,
                        )?.label;
                        const recurrence = options.recurrences.find(
                            ({ value }) => value === cost.recurrence,
                        )?.label;
                        const start = formatMonth(cost.startsOn);
                        const repeats =
                            cost.recurrence === 'once'
                                ? `${recurrence}, ${start}`
                                : `${recurrence} from ${start}`;
                        const until = cost.endsOn
                            ? `Until ${formatMonth(cost.endsOn)}`
                            : null;
                        const covers =
                            cost.scope === 'all_units'
                                ? options.scopes.find(
                                      ({ value }) => value === cost.scope,
                                  )?.label
                                : `${cost.roomIds.length} ${cost.roomIds.length === 1 ? 'unit' : 'units'}`;

                        return (
                            <TableRow key={cost.id}>
                                <TableCell className="whitespace-normal">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium wrap-anywhere">
                                            {cost.name}
                                        </span>
                                        {cost.archived && (
                                            <Badge variant="secondary">
                                                Archived
                                            </Badge>
                                        )}
                                    </div>
                                    <div className="mt-1 flex flex-col gap-0.5 text-xs text-muted-foreground lg:hidden">
                                        <span>{category}</span>
                                        <span>
                                            {repeats}
                                            {until && ` · ${until}`}
                                        </span>
                                        <span>
                                            {covers} · {allocation}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell className="hidden lg:table-cell">
                                    {category}
                                </TableCell>
                                <TableCell className="text-right">
                                    <MoneyText
                                        amount={cost.amount}
                                        currency={currency}
                                        plain
                                    />
                                </TableCell>
                                <TableCell className="hidden lg:table-cell">
                                    {repeats}
                                    {until && (
                                        <div className="text-xs text-muted-foreground">
                                            {until}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell
                                    className="hidden lg:table-cell"
                                    title={
                                        cost.roomNumbers.join(', ') || undefined
                                    }
                                >
                                    {covers}
                                </TableCell>
                                <TableCell className="hidden lg:table-cell">
                                    {allocation}
                                </TableCell>
                                {onAction && (
                                    <TableCell>
                                        {!cost.archived && (
                                            <DropdownMenu>
                                                <DropdownMenuTrigger
                                                    render={
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Actions for ${cost.name}`}
                                                        />
                                                    }
                                                >
                                                    <MoreHorizontal />
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            onAction(
                                                                'edit',
                                                                cost,
                                                            )
                                                        }
                                                    >
                                                        Edit
                                                    </DropdownMenuItem>
                                                    {cost.recurrence ===
                                                        'monthly' && (
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                onAction(
                                                                    'stop',
                                                                    cost,
                                                                )
                                                            }
                                                        >
                                                            Stop repeating
                                                        </DropdownMenuItem>
                                                    )}
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onClick={() =>
                                                            onAction(
                                                                'archive',
                                                                cost,
                                                            )
                                                        }
                                                    >
                                                        Archive
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        )}
                                    </TableCell>
                                )}
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </div>
    );
}
