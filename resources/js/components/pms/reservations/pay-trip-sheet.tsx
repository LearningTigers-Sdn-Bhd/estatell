import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { FormError } from '@/components/pms/form-error';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import { PaymentQuoteSummary } from '@/components/pms/payment-quote-summary';
import { ReceivedOnField } from '@/components/pms/received-on-field';
import { SearchableSelect } from '@/components/pms/searchable-select';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { isQuoted, usePaymentQuote } from '@/components/pms/use-payment-quote';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { quote as tripQuote, store } from '@/routes/reservations/trip/payments';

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
    const form = useForm({
        payment_method_id: '',
        amount: Number(money.amountToPay) > 0 ? money.amountToPay : '',
        reference: '',
        received_on: '',
        notes: '',
    });
    const { data, errors } = form;
    const methodId = data.payment_method_id || String(methods[0]?.id ?? '');
    const method = methods.find((one) => String(one.id) === methodId);
    const businessDate = paymentOptions?.businessDate ?? null;
    const receivedOn = data.received_on || (businessDate ?? '');
    const { quote, isCurrent } =
        usePaymentQuote<App.Data.Packages.TripPaymentQuoteData>(
            tripQuote.url({ reservation: reservationId }),
            methodId,
            data.amount,
        );
    const ready = isQuoted(quote);

    const submit = () => {
        form.transform((values) => ({
            ...values,
            payment_method_id: methodId,
            received_on: receivedOn,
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
            variant="sheet"
            dirty={form.isDirty}
            discardTitle="Discard this payment?"
            open={open}
            onOpenChange={onOpenChange}
            title="Pay the trip"
            description="One payment for every stay. Each lodge records its share as an advance on its own folio, split by what each stay still owes."
            errors={errors}
            onSubmit={submit}
            submitLabel={
                <>
                    Record
                    {ready && (
                        <MoneyText amount={quote.total} currency={currency} />
                    )}
                </>
            }
            processing={form.processing}
            submitDisabled={!ready || !isCurrent}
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
                {money.amountToPay !== money.balanceDue && (
                    <>
                        <dt className="font-medium">To pay every stay</dt>
                        <dd className="text-end font-medium tabular-nums">
                            <MoneyText
                                amount={money.amountToPay}
                                currency={currency}
                            />
                        </dd>
                    </>
                )}
            </dl>
            <Field data-invalid={!!errors.payment_method_id}>
                <FieldLabel htmlFor="pay-trip-method">Method</FieldLabel>
                <SearchableSelect
                    id="pay-trip-method"
                    options={methods.map((one) => ({
                        value: String(one.id),
                        label: one.name,
                    }))}
                    value={methodId}
                    onValueChange={(value) =>
                        form.setData('payment_method_id', value)
                    }
                    clearable={false}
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
                    {money.amountToPay !== money.balanceDue &&
                        'More than the balance, because one stay is in credit. '}
                    Paying everything owed pays every stay in full. A part
                    payment is shared in proportion to what each stay owes.
                </FieldDescription>
                <FieldError>{errors.amount}</FieldError>
            </Field>
            <ReceivedOnField
                id="pay-trip-received-on"
                value={receivedOn}
                onChange={(value) => form.setData('received_on', value)}
                businessDate={businessDate}
                error={errors.received_on}
            />
            <Field data-invalid={!!errors.reference}>
                <FieldLabel htmlFor="pay-trip-reference">
                    Reference{method?.requiresReference ? '' : ' (optional)'}
                </FieldLabel>
                <Input
                    id="pay-trip-reference"
                    maxLength={100}
                    placeholder="e.g. Visa ending 4242"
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
            {quote?.error && <FormError errors={{ form: quote.error }} />}
            {ready && (
                <PaymentQuoteSummary
                    quote={quote}
                    trip={quote}
                    currency={currency}
                />
            )}
        </FormOverlay>
    );
}

/**
 * Pay the trip, from the Trip card: one amount on one method, recorded at every lodge of the trip as each stay's
 * share. The server splits it by each stay's balance and shows each share before the user confirms; the toast names the
 * one receipt.
 */
export function PayTripSheet(props: Props) {
    return <PayTripForm key={useFreshOnOpen(props.open)} {...props} />;
}
