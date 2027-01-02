import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { MoneyText } from '@/components/pms/money-text';
import { ShareLine } from '@/components/pms/payment-quote-summary';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { useRetainedValue } from '@/components/pms/use-retained-value';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { folioRoutes } from '@/components/pms/folio/folio-owner';
import type { FolioOwner } from '@/components/pms/folio/folio-owner';

type Row = App.Data.Folio.FolioRowData;

function VoidForm({
    open,
    onClose,
    owner,
    folioId,
    row,
    currency,
}: {
    open: boolean;
    onClose: () => void;
    owner: FolioOwner;
    folioId: number;
    row: Row;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const [key] = useState(() => crypto.randomUUID());

    return (
        <AlertDialog open={open} onOpenChange={(next) => !next && onClose()}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Void {row.description}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        All of{' '}
                        <MoneyText
                            amount={row.tripPayment?.amount ?? row.amount}
                            currency={currency}
                        />{' '}
                        goes back to the same method
                        {row.tripPayment && ', on every booking of the trip'}.
                        Use this only for a payment recorded by mistake today. A
                        surcharge stays: reverse it on its own if needed.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {row.tripPayment && (
                    <dl className="flex flex-col gap-1 rounded-lg bg-muted px-3 py-2 text-sm">
                        {row.tripPayment.shares.map((share) => (
                            <ShareLine
                                key={share.reference}
                                share={share}
                                currency={currency}
                            />
                        ))}
                    </dl>
                )}
                <Form
                    {...folioRoutes(owner).voidPayment(
                        folioId,
                        row.paymentId ?? 0,
                    ).form}
                    transform={(data) => ({ ...data, idempotency_key: key })}
                    options={{ preserveScroll: true, except: KEEP_OPTIONS }}
                    onSuccess={onClose}
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                data-invalid={!!errors.notes}
                                className="pb-4"
                            >
                                <FieldLabel htmlFor="void-notes">
                                    Notes
                                </FieldLabel>
                                <Textarea
                                    id="void-notes"
                                    name="notes"
                                    maxLength={500}
                                    rows={2}
                                    placeholder="e.g. Wrong amount keyed in"
                                    aria-invalid={!!errors.notes}
                                />
                                <FieldError>{errors.notes}</FieldError>
                            </Field>
                            {errors.form && (
                                <p className="pb-2 text-sm text-destructive">
                                    {errors.form}
                                </p>
                            )}
                            <AlertDialogFooter>
                                <AlertDialogCancel>Cancel</AlertDialogCancel>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                    focusableWhenDisabled
                                >
                                    {processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Void payment
                                </Button>
                            </AlertDialogFooter>
                        </>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}

/**
 * Voids a payment taken today by mistake after a confirmation: all of it goes back to its own method. A refusal (an
 * older payment, a payment that already has a refund) shows in the Dialog. A share of a whole trip payment voids the
 * whole payment, because it has one receipt.
 */
export function VoidPaymentDialog({
    owner,
    folioId,
    row,
    currency,
    onClose,
}: {
    owner: FolioOwner;
    folioId: number;
    row: Row | null;
    currency: App.Data.Property.CurrencyData | null;
    onClose: () => void;
}) {
    const open = row !== null;
    const kept = useRetainedValue(row);
    const fresh = useFreshOnOpen(open);

    if (kept === null) {
        return null;
    }

    return (
        <VoidForm
            key={`${kept.lineId}-${fresh}`}
            open={open}
            onClose={onClose}
            owner={owner}
            folioId={folioId}
            row={kept}
            currency={currency}
        />
    );
}
