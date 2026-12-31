import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/reservations/trip/payments';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    money: App.Data.Packages.TripMoneyData;
    paymentOptions?: App.Data.Payments.PaymentFormOptionsData;
    currency: App.Data.Property.CurrencyData | null;
};

function PayTripForm({
    open,
    onOpenChange,
    reservationId,
    money,
    paymentOptions,
    currency,
}: Props) {
    useFormOptions(open, paymentOptions !== undefined, 'paymentOptions');

    const [key] = useState(() => crypto.randomUUID());
    const methods = (paymentOptions?.methods ?? []).filter(
        (method) => !method.isOldSystem && !method.isOtaCollected,
    );
    const balance = Number(money.balanceDue);
    const form = useForm({
        payment_method_id: '',
        amount: balance > 0 ? money.balanceDue : '',
        reference: '',
        notes: '',
    });
    const { data, errors } = form;
    const methodId = data.payment_method_id || String(methods[0]?.id ?? '');
    const method = methods.find((one) => String(one.id) === methodId);

    const submit = () => {
        form.transform((values) => ({
            ...values,
            payment_method_id: methodId,
            idempotency_key: key,
        }));
        form.post(store.url({ reservation: reservationId }), {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title="Pay the trip"
            description="One payment for every stay. Each lodge records its share as an advance on its own folio, split by what each stay still owes."
            errors={errors}
            onSubmit={submit}
            submitLabel="Record payment"
            processing={form.processing}
            loading={paymentOptions === undefined}
        >
            <dl className="grid grid-cols-2 gap-1 text-sm">
                <dt className="text-muted-foreground">Trip total</dt>
                <dd className="text-end tabular-nums">
                    <MoneyText amount={money.total} currency={currency} />
                </dd>
                <dt className="text-muted-foreground">Paid</dt>
                <dd className="text-end tabular-nums">
                    <MoneyText amount={money.paid} currency={currency} />
                </dd>
                <dt className="font-medium">Balance due</dt>
                <dd className="text-end font-medium tabular-nums">
                    <MoneyText amount={money.balanceDue} currency={currency} />
                </dd>
            </dl>
            <Field data-invalid={!!errors.payment_method_id}>
                <FieldLabel htmlFor="pay-trip-method">Method</FieldLabel>
                <EnumSelect
                    id="pay-trip-method"
                    options={methods.map((one) => ({
                        value: String(one.id),
                        label: one.name,
                    }))}
                    value={methodId}
                    onValueChange={(value) =>
                        form.setData('payment_method_id', value)
                    }
                />
                <FieldDescription>
                    Each other lodge uses its own method of the same type and
                    name.
                </FieldDescription>
                <FieldError>{errors.payment_method_id}</FieldError>
            </Field>
            <Field data-invalid={!!errors.amount}>
                <FieldLabel htmlFor="pay-trip-amount">Amount</FieldLabel>
                <MoneyInput
                    id="pay-trip-amount"
                    value={data.amount}
                    onChange={(value) => form.setData('amount', value)}
                    currency={currency}
                    invalid={!!errors.amount}
                />
                <FieldDescription>
                    The whole balance pays every stay in full. A part payment is
                    shared in proportion to what each stay owes.
                </FieldDescription>
                <FieldError>{errors.amount}</FieldError>
            </Field>
            <Field data-invalid={!!errors.reference}>
                <FieldLabel htmlFor="pay-trip-reference">
                    Reference{method?.requiresReference ? '' : ' (optional)'}
                </FieldLabel>
                <Input
                    id="pay-trip-reference"
                    value={data.reference}
                    onChange={(event) =>
                        form.setData('reference', event.target.value)
                    }
                />
                <FieldError>{errors.reference}</FieldError>
            </Field>
            <Field data-invalid={!!errors.notes}>
                <FieldLabel htmlFor="pay-trip-notes">
                    Notes (optional)
                </FieldLabel>
                <Input
                    id="pay-trip-notes"
                    value={data.notes}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                />
                <FieldError>{errors.notes}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/**
 * Pay the trip, from the Trip card: one amount on one method, recorded at every lodge of the trip as each stay's
 * share. The server splits it by each stay's balance; the toast names the one receipt.
 */
export function PayTripDialog(props: Props) {
    return <PayTripForm key={useFreshOnOpen(props.open)} {...props} />;
}
