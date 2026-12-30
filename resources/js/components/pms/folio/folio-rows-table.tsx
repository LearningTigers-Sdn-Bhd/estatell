import {
    ArrowRightLeft,
    Ban,
    ChevronDown,
    CircleMinus,
    CirclePlus,
    Clock,
    FileText,
    Printer,
    MoreHorizontal,
    PencilLine,
    RefreshCw,
    RotateCcw,
    Pencil,
    Scissors,
    Tag,
    Undo2,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { PosFolioReceiptSheet } from '@/components/pms/pos-receipt-sheet';
import { Link } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { Button } from '@/components/ui/button';
import { useCanCorrectMoney } from '@/hooks/use-is-impersonating';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { folioRoutes } from '@/components/pms/folio/folio-owner';
import type { FolioOwner } from '@/components/pms/folio/folio-owner';

type Row = App.Data.Folio.FolioRowData;

const TAG_ICONS: Record<App.Enums.FolioRowTag, LucideIcon> = {
    scheduled: Clock,
    overridden: PencilLine,
    reversed: Ban,
    reversal: Undo2,
    refund: RotateCcw,
    manual: PencilLine,
};

const TAG_TONES: Record<App.Enums.Tone, string> = {
    neutral: 'text-muted-foreground',
    info: 'text-info',
    success: 'text-success',
    warning: 'text-warning',
    danger: 'text-destructive',
};

const ROW_TINTS: Partial<Record<App.Enums.Tone, string>> = {
    info: 'bg-info/5 hover:bg-info/10',
    success: 'bg-success/5 hover:bg-success/10',
    warning: 'bg-warning/5 hover:bg-warning/10',
    danger: 'bg-destructive/5 hover:bg-destructive/10',
};

/** The row takes the tone of its first marker that has one. Neutral markers leave the row plain. */
function rowTint(row: Row): string | undefined {
    const tag = row.tags.find((one) => ROW_TINTS[one.tone] !== undefined);

    return tag === undefined ? undefined : ROW_TINTS[tag.tone];
}

/**
 * A row marker as an icon. The label is the tooltip and the accessible name, so the meaning never rests on color. A
 * Scheduled marker shows on top-level rows only: its discount and tax rows sit under it and the section header already
 * says Scheduled.
 */
function RowTag({ tag, row }: { tag: App.Data.Shared.BadgeData; row: Row }) {
    const Icon = TAG_ICONS[tag.value as App.Enums.FolioRowTag];

    if (Icon === undefined || (tag.value === 'scheduled' && row.level > 0)) {
        return null;
    }

    return (
        <Tooltip>
            <TooltipTrigger
                render={
                    <span
                        role="img"
                        aria-label={tag.label}
                        tabIndex={0}
                        className={cn(
                            'inline-flex shrink-0 items-center',
                            TAG_TONES[tag.tone],
                        )}
                    />
                }
            >
                <Icon className="size-4" />
            </TooltipTrigger>
            <TooltipContent>{tag.label}</TooltipContent>
        </Tooltip>
    );
}

const SECTIONS: Record<Row['state'], string> = {
    old: 'Old system',
    posted: 'Posted',
    scheduled: 'Scheduled',
};

/**
 * The Old system rows, the Posted rows, then the Scheduled rows, as the server sent them. The Old system header is a
 * button like Scheduled, with the section total and the Edit old folio link; it starts collapsed. Scheduled, Reversed and Reversal rows are muted,
 * the Scheduled header collapses its rows (open by default), a Reversed row is struck through, a row takes the tone of its marker as a light tint, and children (a discount, then its tax) are indented. Row markers are icons. A payment shows its reference under the method. The Unit column shows only
 * when a row names a unit. A row with `onFolio` is the parent charge of the taxes under it, kept on another folio: it is muted, shows "—" for the amount and links to that folio.
 * A credit move row with `pairFolio` shows ⇄ after its description, a link to the folio of the other line of its pair.
 */
export function FolioRowsTable({
    owner,
    folioId,
    rows,
    currency,
    onAction,
    onPrintVoucher,
    oldSystem = null,
}: {
    owner: FolioOwner;
    folioId: number;
    rows: Row[];
    currency: App.Data.Property.CurrencyData | null;
    /** The OLD SYSTEM header: its title, the total of its rows and the link that edits the old folio (inside the migration window). */
    oldSystem?: {
        title: string | null;
        total: string | null;
        editUrl: string | null;
    } | null;
    onPrintVoucher: (row: Row) => void;
    onAction: (
        row: Row,
        action:
            | 'reverse'
            | 'undo_credit_move'
            | 'undo_tax_move'
            | 'move'
            | 'remove_discount'
            | 'remove_rounding'
            | 'refund'
            | 'void'
            | 'correct_price'
            | 'edit'
            | 'split'
            | 'remove_tax'
            | 'add_tax'
            | 'recalculate_tax'
            | 'change_opening_balance',
    ) => void;
}) {
    const canCorrectMoney = useCanCorrectMoney();
    const [scheduledOpen, setScheduledOpen] = useState(true);
    const [oldOpen, setOldOpen] = useState(false);
    const [posReceipt, setPosReceipt] = useState<number | null>(null);
    const scheduledCount = rows.filter(
        (row) => row.state === 'scheduled' && row.onFolio === null,
    ).length;
    const oldCount = rows.filter((row) => row.state === 'old').length;
    const showUnit = rows.some((row) => row.unit !== null);
    const hasMenu = (row: Row) =>
        row.actions.length > 0 || row.hasReceipt || row.printable;
    const showActions = rows.some(hasMenu);
    const columns = 3 + (showUnit ? 1 : 0) + (showActions ? 1 : 0);

    return (
        <>
            <div className="overflow-hidden rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Date</TableHead>
                            <TableHead>Description</TableHead>
                            {showUnit && <TableHead>Unit</TableHead>}
                            <TableHead className="text-right">Amount</TableHead>
                            {showActions && (
                                <TableHead className="w-10">
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row, index) => (
                            <Fragment key={row.key}>
                                {row.state !== rows[index - 1]?.state && (
                                    <TableRow className="bg-muted/50 hover:bg-muted/50">
                                        <TableCell
                                            colSpan={columns}
                                            className="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                        >
                                            {row.state === 'old' ? (
                                                <div className="flex items-center justify-between gap-3">
                                                    <button
                                                        type="button"
                                                        aria-expanded={oldOpen}
                                                        onClick={() =>
                                                            setOldOpen(
                                                                (open) => !open,
                                                            )
                                                        }
                                                        className="flex items-center gap-2 uppercase"
                                                    >
                                                        <ChevronDown
                                                            aria-hidden
                                                            className={cn(
                                                                'size-4 transition-transform motion-reduce:transition-none',
                                                                !oldOpen &&
                                                                    '-rotate-90',
                                                            )}
                                                        />
                                                        {oldSystem?.title ??
                                                            'OLD SYSTEM'}
                                                        {!oldOpen && (
                                                            <span className="font-normal normal-case">
                                                                {oldCount} rows
                                                                hidden
                                                            </span>
                                                        )}
                                                    </button>
                                                    <span className="flex items-center gap-4 font-normal normal-case">
                                                        {oldSystem?.editUrl && (
                                                            <Link
                                                                href={
                                                                    oldSystem.editUrl
                                                                }
                                                                className="inline-flex items-center gap-1 text-foreground underline-offset-4 hover:underline"
                                                            >
                                                                <Pencil className="size-3.5" />
                                                                Edit old folio
                                                            </Link>
                                                        )}
                                                        {oldSystem?.total && (
                                                            <span className="text-foreground tabular-nums">
                                                                <MoneyText
                                                                    amount={
                                                                        oldSystem.total
                                                                    }
                                                                    currency={
                                                                        currency
                                                                    }
                                                                    plain
                                                                />
                                                            </span>
                                                        )}
                                                    </span>
                                                </div>
                                            ) : row.state === 'scheduled' ? (
                                                <button
                                                    type="button"
                                                    aria-expanded={
                                                        scheduledOpen
                                                    }
                                                    onClick={() =>
                                                        setScheduledOpen(
                                                            (open) => !open,
                                                        )
                                                    }
                                                    className="flex w-full items-center gap-2 uppercase"
                                                >
                                                    <ChevronDown
                                                        aria-hidden
                                                        className={cn(
                                                            'size-4 transition-transform motion-reduce:transition-none',
                                                            !scheduledOpen &&
                                                                '-rotate-90',
                                                        )}
                                                    />
                                                    {SECTIONS.scheduled}
                                                    {!scheduledOpen && (
                                                        <span className="font-normal normal-case">
                                                            {scheduledCount}{' '}
                                                            rows hidden
                                                        </span>
                                                    )}
                                                </button>
                                            ) : (
                                                SECTIONS[
                                                    row.state as Row['state']
                                                ]
                                            )}
                                        </TableCell>
                                    </TableRow>
                                )}
                                {(row.state === 'scheduled' &&
                                    !scheduledOpen) ||
                                (row.state === 'old' && !oldOpen) ? null : (
                                    <TableRow
                                        className={cn(
                                            (row.state === 'scheduled' ||
                                                row.onFolio !== null ||
                                                row.tags.some(
                                                    (tag) =>
                                                        tag.value ===
                                                            'reversed' ||
                                                        tag.value ===
                                                            'reversal',
                                                )) &&
                                                'text-muted-foreground',
                                            row.tags.some(
                                                (tag) =>
                                                    tag.value === 'reversed',
                                            ) && 'line-through',
                                            rowTint(row),
                                        )}
                                    >
                                        <TableCell>
                                            {row.level === 0 && (
                                                <DateText date={row.date} />
                                            )}
                                            {row.level === 0 &&
                                                row.postedDate !== null && (
                                                    <div className="text-xs text-muted-foreground">
                                                        posted{' '}
                                                        <DateText
                                                            date={
                                                                row.postedDate
                                                            }
                                                        />
                                                    </div>
                                                )}
                                        </TableCell>
                                        <TableCell>
                                            <span
                                                className={cn(
                                                    'flex flex-wrap items-center gap-2',
                                                    row.level === 1 && 'pl-4',
                                                    row.level >= 2 && 'pl-8',
                                                )}
                                            >
                                                {row.level > 0 && (
                                                    <span aria-hidden>↳</span>
                                                )}
                                                {row.pairFolio !== null ? (
                                                    <PairFolioText
                                                        row={row}
                                                        pairFolio={
                                                            row.pairFolio
                                                        }
                                                        owner={owner}
                                                    />
                                                ) : (
                                                    row.description
                                                )}
                                                {row.posOrderId !== null && (
                                                    <button
                                                        type="button"
                                                        className="underline underline-offset-4 hover:text-foreground"
                                                        onClick={() =>
                                                            setPosReceipt(
                                                                row.posOrderId,
                                                            )
                                                        }
                                                    >
                                                        · POS receipt
                                                    </button>
                                                )}
                                                {row.onFolio !== null && (
                                                    <Link
                                                        href={folioRoutes(
                                                            owner,
                                                        ).page(
                                                            String(
                                                                row.onFolio.id,
                                                            ),
                                                        )}
                                                        preserveScroll
                                                        preserveState
                                                        className="inline-flex items-center gap-1 underline-offset-4 hover:text-foreground hover:underline"
                                                    >
                                                        · on {row.onFolio.label}
                                                        <ArrowRightLeft
                                                            aria-hidden
                                                            className="size-3.5"
                                                        />
                                                    </Link>
                                                )}
                                                {row.tags.map((tag) => (
                                                    <RowTag
                                                        key={tag.value}
                                                        tag={tag}
                                                        row={row}
                                                    />
                                                ))}
                                            </span>
                                            {(row.note || row.receivedOn) && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {row.note && (
                                                        <>Ref {row.note}</>
                                                    )}
                                                    {row.note &&
                                                        row.receivedOn &&
                                                        ' · '}
                                                    {row.receivedOn && (
                                                        <>
                                                            Received{' '}
                                                            <DateText
                                                                date={
                                                                    row.receivedOn
                                                                }
                                                            />
                                                        </>
                                                    )}
                                                </span>
                                            )}
                                            {row.notes && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {row.notes}
                                                </span>
                                            )}
                                        </TableCell>
                                        {showUnit && (
                                            <TableCell>{row.unit}</TableCell>
                                        )}
                                        <TableCell className="text-right">
                                            {row.onFolio !== null ? (
                                                <span aria-label="Not on this folio">
                                                    —
                                                </span>
                                            ) : (
                                                <MoneyText
                                                    amount={row.amount}
                                                    currency={currency}
                                                />
                                            )}
                                        </TableCell>
                                        {showActions && (
                                            <TableCell>
                                                {hasMenu(row) && (
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger
                                                            render={
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon-sm"
                                                                    aria-label={`Actions for ${row.description}`}
                                                                />
                                                            }
                                                        >
                                                            <MoreHorizontal />
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent
                                                            align="end"
                                                            className="min-w-52"
                                                        >
                                                            {row.hasReceipt &&
                                                                row.paymentId !==
                                                                    null && (
                                                                    <DropdownMenuItem
                                                                        render={
                                                                            <a
                                                                                href={
                                                                                    folioRoutes(
                                                                                        owner,
                                                                                    ).receipt(
                                                                                        folioId,
                                                                                        row.paymentId,
                                                                                    )
                                                                                        .url
                                                                                }
                                                                                target="_blank"
                                                                                rel="noopener"
                                                                            />
                                                                        }
                                                                    >
                                                                        <FileText />
                                                                        Download
                                                                        receipt
                                                                    </DropdownMenuItem>
                                                                )}
                                                            {row.printable && (
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        onPrintVoucher(
                                                                            row,
                                                                        )
                                                                    }
                                                                >
                                                                    <Printer />
                                                                    Print
                                                                    voucher
                                                                </DropdownMenuItem>
                                                            )}
                                                            {canCorrectMoney &&
                                                                row.actions.includes(
                                                                    'refund',
                                                                ) && (
                                                                    <DropdownMenuItem
                                                                        onClick={() =>
                                                                            onAction(
                                                                                row,
                                                                                'refund',
                                                                            )
                                                                        }
                                                                    >
                                                                        <RotateCcw />
                                                                        Refund
                                                                    </DropdownMenuItem>
                                                                )}
                                                            {canCorrectMoney &&
                                                                row.actions.includes(
                                                                    'void',
                                                                ) && (
                                                                    <DropdownMenuItem
                                                                        onClick={() =>
                                                                            onAction(
                                                                                row,
                                                                                'void',
                                                                            )
                                                                        }
                                                                    >
                                                                        <Ban />
                                                                        Void
                                                                        payment
                                                                    </DropdownMenuItem>
                                                                )}
                                                            {canCorrectMoney &&
                                                                row.actions.includes(
                                                                    'undo_credit_move',
                                                                ) && (
                                                                    <DropdownMenuItem
                                                                        onClick={() =>
                                                                            onAction(
                                                                                row,
                                                                                'undo_credit_move',
                                                                            )
                                                                        }
                                                                    >
                                                                        <Undo2 />
                                                                        Undo
                                                                        move
                                                                    </DropdownMenuItem>
                                                                )}
                                                            {row.actions.includes(
                                                                'correct_price',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'correct_price',
                                                                        )
                                                                    }
                                                                >
                                                                    <Tag />
                                                                    Correct
                                                                    price…
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'edit',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'edit',
                                                                        )
                                                                    }
                                                                >
                                                                    <Pencil />
                                                                    Edit line…
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'undo_tax_move',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'undo_tax_move',
                                                                        )
                                                                    }
                                                                >
                                                                    <Undo2 />
                                                                    Undo move
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'move',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'move',
                                                                        )
                                                                    }
                                                                >
                                                                    <ArrowRightLeft />
                                                                    Move…
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'change_opening_balance',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'change_opening_balance',
                                                                        )
                                                                    }
                                                                >
                                                                    <Pencil />
                                                                    Change
                                                                    opening
                                                                    balance…
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'split',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'split',
                                                                        )
                                                                    }
                                                                >
                                                                    <Scissors />
                                                                    Split…
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'add_tax',
                                                            ) && (
                                                                <>
                                                                    <DropdownMenuSeparator />
                                                                    {row.actions.includes(
                                                                        'remove_tax',
                                                                    ) && (
                                                                        <DropdownMenuItem
                                                                            onClick={() =>
                                                                                onAction(
                                                                                    row,
                                                                                    'remove_tax',
                                                                                )
                                                                            }
                                                                        >
                                                                            <CircleMinus />
                                                                            Remove
                                                                            tax…
                                                                        </DropdownMenuItem>
                                                                    )}
                                                                    <DropdownMenuItem
                                                                        onClick={() =>
                                                                            onAction(
                                                                                row,
                                                                                'add_tax',
                                                                            )
                                                                        }
                                                                    >
                                                                        <CirclePlus />
                                                                        Add tax…
                                                                    </DropdownMenuItem>
                                                                    <DropdownMenuItem
                                                                        onClick={() =>
                                                                            onAction(
                                                                                row,
                                                                                'recalculate_tax',
                                                                            )
                                                                        }
                                                                    >
                                                                        <RefreshCw />
                                                                        Recalculate
                                                                        tax
                                                                    </DropdownMenuItem>
                                                                    <DropdownMenuSeparator />
                                                                </>
                                                            )}
                                                            {row.actions.includes(
                                                                'remove_discount',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    variant="destructive"
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'remove_discount',
                                                                        )
                                                                    }
                                                                >
                                                                    <X />
                                                                    Remove
                                                                    discount
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'remove_rounding',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    variant="destructive"
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'remove_rounding',
                                                                        )
                                                                    }
                                                                >
                                                                    <X />
                                                                    Remove
                                                                    rounding
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.actions.includes(
                                                                'reverse',
                                                            ) && (
                                                                <DropdownMenuItem
                                                                    variant="destructive"
                                                                    onClick={() =>
                                                                        onAction(
                                                                            row,
                                                                            'reverse',
                                                                        )
                                                                    }
                                                                >
                                                                    <Undo2 />
                                                                    Reverse
                                                                </DropdownMenuItem>
                                                            )}
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                )}
                            </Fragment>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <PosFolioReceiptSheet
                orderId={posReceipt}
                currency={currency}
                onClose={() => setPosReceipt(null)}
            />
        </>
    );
}

/**
 * The description of a credit move row with the other folio as a link: the folio name at the end of the description
 * ("Credit from Master") underlines on hover, then ⇄. When the description does not end with that name (the room was
 * renamed since), the description stays plain and only ⇄ links.
 */
function PairFolioText({
    row,
    pairFolio,
    owner,
}: {
    row: Row;
    pairFolio: App.Data.Folio.FolioOptionData;
    owner: FolioOwner;
}) {
    const named = row.description.endsWith(pairFolio.label);
    const href = folioRoutes(owner).page(String(pairFolio.id));

    return (
        <>
            {named
                ? row.description.slice(0, -pairFolio.label.length)
                : `${row.description} `}
            <Link
                href={href}
                preserveScroll
                preserveState
                aria-label={named ? undefined : `Open ${pairFolio.label}`}
                className="inline-flex items-center gap-1 underline-offset-4 hover:text-foreground hover:underline"
            >
                {named && pairFolio.label}
                <ArrowRightLeft aria-hidden className="size-3.5" />
            </Link>
        </>
    );
}
