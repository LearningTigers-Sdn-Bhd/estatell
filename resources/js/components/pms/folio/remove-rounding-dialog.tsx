import { Form } from '@inertiajs/react';
import { MoneyText } from '@/components/pms/money-text';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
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
import { Spinner } from '@/components/ui/spinner';
import { destroy } from '@/routes/reservations/folios/rounding';

/**
 * Removes the folio's rounding after a confirmation. A refusal is an error toast.
 */
export function RemoveRoundingDialog({
    reservationId,
    folioId,
    row,
    currency,
    onClose,
}: {
    reservationId: number;
    folioId: number;
    row: App.Data.Folio.FolioRowData | null;
    currency: App.Data.Property.CurrencyData | null;
    onClose: () => void;
}) {
    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Remove this rounding?</AlertDialogTitle>
                    <AlertDialogDescription>
                        The rounding of{' '}
                        <MoneyText
                            amount={row?.amount ?? '0.00'}
                            currency={currency}
                        />{' '}
                        is reversed. You can post a new one after that.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {row?.lineId != null && (
                    <Form
                        {...destroy.form({
                            reservation: reservationId,
                            folio: folioId,
                            line: row.lineId,
                        })}
                        options={{ preserveScroll: true, except: KEEP_OPTIONS }}
                        onSuccess={onClose}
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
                                    {processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Remove rounding
                                </Button>
                            </AlertDialogFooter>
                        )}
                    </Form>
                )}
            </AlertDialogContent>
        </AlertDialog>
    );
}
