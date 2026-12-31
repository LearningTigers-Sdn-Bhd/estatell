import { Form, Head, Link, router } from '@inertiajs/react';
import { FileCheck, FilePlus2, Printer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ReverseAllocationDialog } from '@/components/pms/city-ledger/reverse-allocation-dialog';
import { useCreditNoteFlow } from '@/components/pms/city-ledger/use-credit-note-flow';
import { IssueCreditNoteDialog } from '@/components/pms/city-ledger/issue-credit-note-dialog';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCanCorrectMoney } from '@/hooks/use-is-impersonating';
import { useCameFrom } from '@/hooks/use-came-from';
import { cn } from '@/lib/utils';
import { show as showCompany } from '@/routes/finance/city-ledger/companies';
import {
    eInvoice as sendEInvoice,
    index,
    pdf,
    show,
    voidMethod as voidInvoice,
} from '@/routes/finance/city-ledger/invoices';
import { show as showEInvoice } from '@/routes/finance/e-invoices';
import { show as showReservation } from '@/routes/reservations';

type Invoice = App.Data.CityLedger.ArInvoiceData;

function Figure({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1 rounded-lg border p-3">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm font-medium">{children}</dd>
        </div>
    );
}

function VoidAction({ invoice }: { invoice: Invoice }) {
    const [open, setOpen] = useState(false);
    const { row } = invoice;

    return (
        <AlertDialog open={open} onOpenChange={setOpen}>
            <AlertDialogTrigger render={<Button variant="outline" />}>
                Void
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Void {row.number}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        {row.type === 'invoice'
                            ? 'The company no longer owes it. The folio stays closed: reopen it, reverse the City ledger line and settle again to issue a new invoice.'
                            : 'The credit is taken back and the invoice owes the money again.'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...voidInvoice.form({ invoice: row.id })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing }) => (
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                Void{' '}
                                {row.type === 'invoice'
                                    ? 'invoice'
                                    : 'credit note'}
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}

type EInvoice = {
    submission: {
        id: number;
        number: string;
        status: { value: string; label: string; tone: App.Enums.Tone };
    } | null;
    reported_in: { id: number; number: string; summary: boolean } | null;
    can_send: boolean;
} | null;

export default function InvoiceShow({
    invoice,
    eInvoice,
    currency,
    openCreditNote,
}: {
    invoice: Invoice;
    eInvoice: EInvoice;
    currency: App.Data.Property.CurrencyData | null;
    openCreditNote: boolean;
}) {
    const back = useCameFrom(show.url({ invoice: invoice.row.id }), {
        href: index.url(),
        label: 'Invoices',
    });
    const canCorrectMoney = useCanCorrectMoney();
    const {
        crediting,
        setCrediting,
        reversing,
        reverse,
        reverseFromCredit,
        closeReverse,
    } = useCreditNoteFlow(openCreditNote);

    // Drop ?credit=1 after the first open, so a reload of this visit does not reopen the Dialog.
    useEffect(() => {
        if (openCreditNote) {
            router.replace({
                url: show.url({ invoice: invoice.row.id }),
                preserveScroll: true,
                preserveState: true,
            });
        }
    }, [openCreditNote, invoice.row.id]);
    const { row } = invoice;
    const isInvoice = row.type === 'invoice';
    const money = (amount: string) => (
        <MoneyText amount={amount} currency={currency} />
    );

    return (
        <>
            <Head title={`${row.typeLabel} ${row.number}`} />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title={`${row.typeLabel} ${row.number}`}
                    description={
                        <Link
                            href={showCompany.url({ company: row.companyId })}
                            className="underline underline-offset-2"
                        >
                            {row.companyName}
                        </Link>
                    }
                    back={back}
                    badge={
                        <>
                            <StatusBadge status={row.status} />
                            {row.migrated && (
                                <Badge variant="secondary">Migrated</Badge>
                            )}
                            {eInvoice?.reported_in && (
                                <Link
                                    href={showEInvoice.url({
                                        submission: eInvoice.reported_in.id,
                                    })}
                                    title="Open the e-invoice"
                                >
                                    <Badge variant="secondary">
                                        {eInvoice.reported_in.summary
                                            ? `In monthly summary ${eInvoice.reported_in.number}`
                                            : `E-invoiced as ${eInvoice.reported_in.number}`}
                                    </Badge>
                                </Link>
                            )}
                            {eInvoice?.submission && (
                                <Link
                                    href={showEInvoice.url({
                                        submission: eInvoice.submission.id,
                                    })}
                                    title="Open the e-invoice"
                                >
                                    <StatusBadge
                                        status={{
                                            ...eInvoice.submission.status,
                                            label: `E-invoice: ${eInvoice.submission.status.label}`,
                                        }}
                                    />
                                </Link>
                            )}
                        </>
                    }
                    actions={
                        <>
                            {!row.migrated && (
                                <a
                                    href={pdf.url({ invoice: row.id })}
                                    target="_blank"
                                    rel="noreferrer"
                                    className={buttonVariants({
                                        variant: 'outline',
                                    })}
                                >
                                    <Printer data-icon="inline-start" />
                                    Download PDF
                                </a>
                            )}
                            {invoice.canCreditNote && canCorrectMoney && (
                                <Button
                                    variant="outline"
                                    onClick={() => setCrediting(true)}
                                >
                                    <FilePlus2 data-icon="inline-start" />
                                    Issue credit note
                                </Button>
                            )}
                            {invoice.canVoid && canCorrectMoney && (
                                <VoidAction invoice={invoice} />
                            )}
                            {eInvoice?.can_send && (
                                <Form
                                    {...sendEInvoice.form({ invoice: row.id })}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            focusableWhenDisabled
                                        >
                                            {processing ? (
                                                <Spinner data-icon="inline-start" />
                                            ) : (
                                                <FileCheck data-icon="inline-start" />
                                            )}
                                            {eInvoice.submission
                                                ? 'Send e-invoice again'
                                                : 'Send e-invoice to LHDN'}
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </>
                    }
                />

                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Figure label="Issued">
                        <DateText date={row.issuedOn} />
                    </Figure>
                    {row.dueOn !== null && (
                        <Figure label="Due">
                            <span
                                className={cn(
                                    row.overdue && 'text-destructive',
                                )}
                            >
                                <DateText date={row.dueOn} />
                                {row.overdue && ' · Overdue'}
                            </span>
                        </Figure>
                    )}
                    <Figure label="Amount">{money(row.amount)}</Figure>
                    {isInvoice && (
                        <>
                            <Figure label="Credit notes">
                                {money(invoice.credited)}
                            </Figure>
                            <Figure label="Balance">
                                {money(row.balance ?? '0.00')}
                            </Figure>
                        </>
                    )}
                    {invoice.reservationId !== null && (
                        <Figure label="Reservation">
                            <Link
                                href={showReservation.url({
                                    reservation: invoice.reservationId,
                                })}
                                className="underline underline-offset-2"
                            >
                                {invoice.reservationReference}
                            </Link>
                            {invoice.folioNumber &&
                                ` · Folio ${invoice.folioNumber}`}
                        </Figure>
                    )}
                    {invoice.creditForId !== null && (
                        <Figure label="Corrects invoice">
                            <Link
                                href={show.url({
                                    invoice: invoice.creditForId,
                                })}
                                className="underline underline-offset-2"
                            >
                                {invoice.creditForNumber}
                            </Link>
                        </Figure>
                    )}
                    {row.migrated && (
                        <Figure label="Source">
                            Old system · {row.number}. The PDF is in the old
                            PMS.
                        </Figure>
                    )}
                    {invoice.reason && (
                        <Figure label="Reason">{invoice.reason}</Figure>
                    )}
                </dl>

                {isInvoice && (
                    <section className="flex flex-col gap-3">
                        <h2 className="text-base font-medium">Credit notes</h2>
                        {invoice.creditNotes.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No credit notes.
                            </p>
                        ) : (
                            <div className="overflow-hidden rounded-lg border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Number</TableHead>
                                            <TableHead>Issued</TableHead>
                                            <TableHead>Amount</TableHead>
                                            <TableHead>Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {invoice.creditNotes.map((note) => (
                                            <TableRow key={note.id}>
                                                <TableCell>
                                                    <Link
                                                        href={show.url({
                                                            invoice: note.id,
                                                        })}
                                                        className="font-medium underline-offset-2 hover:underline"
                                                    >
                                                        {note.number}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>
                                                    <DateText
                                                        date={note.issuedOn}
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    {money(note.amount)}
                                                </TableCell>
                                                <TableCell>
                                                    <StatusBadge
                                                        status={note.status}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </section>
                )}

                {isInvoice && invoice.allocations.length > 0 && (
                    <section className="flex flex-col gap-3">
                        <h2 className="text-base font-medium">Payments</h2>
                        <div className="overflow-hidden rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Receipt</TableHead>
                                        <TableHead>Received</TableHead>
                                        <TableHead>Amount</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="w-10" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {invoice.allocations.map((allocation) => (
                                        <TableRow key={allocation.id}>
                                            <TableCell className="font-medium">
                                                {allocation.receiptNumber}
                                            </TableCell>
                                            <TableCell>
                                                <DateText
                                                    date={allocation.receivedOn}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                {money(allocation.amount)}
                                                {allocation.shares.map(
                                                    (share) => (
                                                        <div
                                                            key={
                                                                share.propertyId
                                                            }
                                                            className="text-xs text-muted-foreground"
                                                        >
                                                            {share.propertyName}{' '}
                                                            {money(
                                                                share.amount,
                                                            )}
                                                        </div>
                                                    ),
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {allocation.isReversed ? (
                                                    <span
                                                        title={
                                                            allocation.reversalReason ??
                                                            undefined
                                                        }
                                                        className="text-muted-foreground"
                                                    >
                                                        Reversed
                                                    </span>
                                                ) : (
                                                    'Applied'
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {allocation.canReverse &&
                                                    canCorrectMoney && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                reverse(
                                                                    allocation,
                                                                )
                                                            }
                                                        >
                                                            Reverse
                                                        </Button>
                                                    )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </section>
                )}

                {invoice.lines.length > 0 && (
                    <section className="flex flex-col gap-3">
                        <h2 className="text-base font-medium">Folio lines</h2>
                        <div className="overflow-hidden rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Date</TableHead>
                                        <TableHead>Description</TableHead>
                                        <TableHead className="text-right">
                                            Amount
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {invoice.lines.map((line, position) => (
                                        <TableRow key={position}>
                                            <TableCell>
                                                <DateText
                                                    date={line.postingDate}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                {line.description}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {money(line.amount)}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </section>
                )}
            </div>

            <ReverseAllocationDialog
                allocation={reversing}
                onClose={closeReverse}
                currency={currency}
            />

            {invoice.canCreditNote && canCorrectMoney && (
                <IssueCreditNoteDialog
                    open={crediting}
                    onOpenChange={setCrediting}
                    invoice={invoice}
                    currency={currency}
                    onReverse={reverseFromCredit}
                />
            )}
        </>
    );
}

InvoiceShow.layout = (props: { invoice: Invoice }) => ({
    breadcrumbs: [
        { title: 'Invoices', href: index() },
        {
            title: props.invoice.row.number,
            href: show({ invoice: props.invoice.row.id }),
        },
    ],
});
