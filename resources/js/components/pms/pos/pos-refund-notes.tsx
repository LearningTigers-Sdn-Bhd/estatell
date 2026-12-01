import { Link } from '@inertiajs/react';
import { FileWarning } from 'lucide-react';
import { MoneyText } from '@/components/pms/money-text';
import { ResolveForm } from '@/components/pms/pos/pos-unapplied-payments';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { show as showEInvoice } from '@/routes/finance/e-invoices';
import { einvoiceNote, show } from '@/routes/finance/pos-orders';

export type RefundNeedingNote = {
    refundId: number;
    refundNumber: string | null;
    saleOrderId: number;
    saleNumber: string | null;
    amount: string;
    submissionId: number;
    submissionNumber: string;
    submissionStatus: string;
};

/** Refunds of sales already on an e-invoice. Staff issue the refund note on that e-invoice, then record its number here. */
export function PosRefundNotes({
    refunds,
    currency,
    canRecord,
    canViewEInvoices,
}: {
    refunds: RefundNeedingNote[];
    currency: App.Data.Property.CurrencyData | null;
    canRecord: boolean;
    canViewEInvoices: boolean;
}) {
    if (refunds.length === 0) {
        return null;
    }

    return (
        <Alert>
            <FileWarning aria-hidden />
            <AlertTitle>
                {refunds.length === 1
                    ? '1 refund needs an e-invoice refund note'
                    : `${refunds.length} refunds need an e-invoice refund note`}
            </AlertTitle>
            <AlertDescription>
                <p>
                    The sale is already on an e-invoice. Open it, issue a refund
                    note for this amount, then record the note number here.
                </p>
                <ul className="flex w-full flex-col gap-3">
                    {refunds.map((refund) => (
                        <li
                            key={refund.refundId}
                            className="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span>
                                <MoneyText
                                    amount={refund.amount}
                                    currency={currency}
                                />{' '}
                                refunded (
                                <Link
                                    href={show.url({ order: refund.refundId })}
                                    className="font-medium underline"
                                >
                                    {refund.refundNumber ?? 'View refund'}
                                </Link>
                                ) from receipt {refund.saleNumber}, e-invoice{' '}
                                {canViewEInvoices ? (
                                    <Link
                                        href={showEInvoice.url({
                                            submission: refund.submissionId,
                                        })}
                                        className="font-medium underline"
                                    >
                                        {refund.submissionNumber}
                                    </Link>
                                ) : (
                                    refund.submissionNumber
                                )}{' '}
                                ({refund.submissionStatus}).
                            </span>
                            {canRecord && (
                                <ResolveForm
                                    url={einvoiceNote.url({
                                        order: refund.refundId,
                                    })}
                                    field="note_number"
                                    label={`Refund note number for ${refund.refundNumber}`}
                                    placeholder="Refund note no."
                                    submitLabel="Record note"
                                    maxLength={100}
                                />
                            )}
                        </li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
