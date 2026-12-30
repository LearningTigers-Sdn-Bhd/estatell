import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { store } from '@/routes/reservations/folios/rounding';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    folio: App.Data.Folio.FolioData;
    currency: App.Data.Property.CurrencyData | null;
};

function PostRoundingForm({
    open,
    onOpenChange,
    reservationId,
    folio,
    currency,
}: Props) {
    const form = useForm({ amount: folio.suggestedRounding ?? '' });
    const { errors } = form;

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title="Post rounding"
            description="Clear the last few sen of this folio. It is not a payment, and the tax does not change."
            errors={errors}
            onSubmit={() =>
                form.post(
                    store.url({
                        reservation: reservationId,
                        folio: Number(folio.key),
                    }),
                    {
                        preserveScroll: true,
                        except: KEEP_OPTIONS,
                        onSuccess: () => onOpenChange(false),
                    },
                )
            }
            submitLabel="Post rounding"
            processing={form.processing}
            submitDisabled={form.data.amount.trim() === ''}
        >
            <Field data-invalid={!!errors.amount}>
                <FieldLabel htmlFor="rounding-amount">Amount</FieldLabel>
                <MoneyInput
                    id="rounding-amount"
                    value={form.data.amount}
                    onChange={(value) => form.setData('amount', value)}
                    currency={currency}
                    placeholder="-0.01"
                    invalid={!!errors.amount}
                />
                <FieldDescription>
                    From -0.05 to 0.05. A minus amount lowers the total.
                </FieldDescription>
                <FieldError>{errors.amount}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/**
 * Posts a rounding on an open reservation folio. The amount starts as the one that brings the projected total to 0.00,
 * when that is 0.05 or less.
 */
export function PostRoundingDialog(props: Props) {
    return <PostRoundingForm key={useFreshOnOpen(props.open)} {...props} />;
}
