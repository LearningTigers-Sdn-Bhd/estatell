import { useForm } from '@inertiajs/react';
import { BedDouble, Route } from 'lucide-react';
import { useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import { QuoteLine, ShareLine } from '@/components/pms/payment-quote-summary';
import { RefundMethodFields } from '@/components/pms/folio/refund-method-fields';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { PaymentQuoteError } from '@/components/pms/payment-quote-error';
import { isQuoted, usePaymentQuote } from '@/components/pms/use-payment-quote';
import { useRetainedValue } from '@/components/pms/use-retained-value';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { folioRoutes } from '@/components/pms/folio/folio-owner';
import type { FolioOwner } from '@/components/pms/folio/folio-owner';

type Row = App.Data.Folio.FolioRowData;
type Scope = App.Enums.TripPaymentScope;

type FormProps = {
    open: boolean;
    onClose: () => void;
    owner: FolioOwner;
    folioId: number;
    row: Row;
    currency: App.Data.Property.CurrencyData | null;
    canOtherMethod: boolean;
    options?: App.Data.Payments.PaymentFormOptionsData;
};

function RefundForm({
    open,
    onClose,
    owner,
    folioId,
    row,
    currency,
    canOtherMethod,
    options,
}: FormProps) {
    useFormOptions(
        open && canOtherMethod && row.methodType !== 'online',
        options !== undefined,
        'paymentOptions',
    );

    const [key] = useState(() => crypto.randomUUID());
    const trip = row.tripPayment;
    const [scope, setScope] = useState<Scope>(trip?.startsOn ?? 'this_stay');
    const wholeTrip = trip !== null && scope === 'whole_trip';
    const leftOf = (of: Scope): string =>
        (of === 'whole_trip' ? trip?.left : row.refundable) ?? '';
    const form = useForm({
        amount: leftOf(scope),
        reference: '',
        payment_method_id: '',
        reason: '',
        notes: '',
    });
    const { data, errors } = form;
    const isOnline = row.methodType === 'online';
    const { quote, isCurrent, failed, retry } =
        usePaymentQuote<App.Data.Packages.TripRefundQuoteData>(
            wholeTrip
                ? folioRoutes(owner).tripRefundQuote(
                      folioId,
                      row.paymentId ?? 0,
                  ).url
                : null,
            data.payment_method_id === '' ? null : data.payment_method_id,
            data.amount,
        );

    /** Moves the amount along only while it is still the one the form filled in. */
    const changeScope = (next: Scope) => {
        setScope(next);
        form.setData((previous) => ({
            ...previous,
            amount:
                previous.amount === leftOf(scope)
                    ? leftOf(next)
                    : previous.amount,
        }));
    };

    const submit = () => {
        form.transform((values) => ({
            ...values,
            reason: values.payment_method_id === '' ? '' : values.reason,
            scope: wholeTrip ? 'whole_trip' : 'this_stay',
            idempotency_key: key,
        }));
        form.post(folioRoutes(owner).refund(folioId, row.paymentId ?? 0).url, {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: onClose,
        });
    };

    return (
        <FormOverlay
            variant="sheet"
            dirty={
                data.reference !== '' ||
                data.notes !== '' ||
                data.reason !== '' ||
                data.amount !== leftOf(scope)
            }
            discardTitle="Discard this refund?"
            open={open}
            onOpenChange={(next) => !next && onClose()}
            title={`Refund ${row.description}`}
            description={
                isOnline
                    ? 'Curlec gives the money back to the card or bank that paid. The refund posts on this folio when Curlec confirms it.'
                    : wholeTrip
                      ? 'Each part posts on its own folio, at its own property. A surcharge stays: reverse it on its own if needed.'
                      : 'The refund posts on this folio. A surcharge stays: reverse it on its own if needed.'
            }
            errors={errors}
            onSubmit={submit}
            submitLabel="Refund"
            processing={form.processing}
            submitDisabled={
                data.amount === '' ||
                (wholeTrip && (!isQuoted(quote) || !isCurrent))
            }
        >
            {trip && (
                <ChoiceCards
                    id="refund-scope"
                    legend="Refund"
                    value={scope}
                    onValueChange={(value) => changeScope(value as Scope)}
                    choices={[
                        {
                            value: 'whole_trip',
                            label: 'Whole trip payment',
                            description:
                                'Shared by what is left on each booking.',
                            icon: Route,
                        },
                        {
                            value: 'this_stay',
                            label:
                                owner.kind === 'event'
                                    ? 'This day trip only'
                                    : 'This stay only',
                            description: 'Only the share on this folio.',
                            icon: BedDouble,
                        },
                    ]}
                />
            )}
            <Field data-invalid={!!errors.amount}>
                <FieldLabel htmlFor="refund-amount">Amount</FieldLabel>
                <MoneyInput
                    id="refund-amount"
                    value={data.amount}
                    onChange={(value) => form.setData('amount', value)}
                    currency={currency}
                    invalid={!!errors.amount}
                />
                {leftOf(scope) !== '' && (
                    <FieldDescription>
                        Up to{' '}
                        <MoneyText amount={leftOf(scope)} currency={currency} />{' '}
                        can be refunded.
                    </FieldDescription>
                )}
                <FieldError>{errors.amount}</FieldError>
            </Field>
            {canOtherMethod && !isOnline && (
                <RefundMethodFields
                    idPrefix="refund"
                    methods={options?.methods ?? []}
                    sourceIsCash={row.methodType === 'cash'}
                    methodId={data.payment_method_id}
                    reason={data.reason}
                    onMethodId={(value) =>
                        form.setData('payment_method_id', value)
                    }
                    onReason={(value) => form.setData('reason', value)}
                    errors={errors}
                />
            )}
            {!isOnline && (
                <Field data-invalid={!!errors.reference}>
                    <FieldLabel htmlFor="refund-reference">
                        Reference (optional)
                    </FieldLabel>
                    <Input
                        id="refund-reference"
                        maxLength={100}
                        placeholder="e.g. RF-1024"
                        value={data.reference}
                        onChange={(event) =>
                            form.setData('reference', event.target.value)
                        }
                        aria-invalid={!!errors.reference}
                    />
                    <FieldError>{errors.reference}</FieldError>
                </Field>
            )}
            {!isOnline && (
                <Field data-invalid={!!errors.notes}>
                    <FieldLabel htmlFor="refund-notes">Notes</FieldLabel>
                    <Textarea
                        id="refund-notes"
                        maxLength={500}
                        rows={2}
                        placeholder="e.g. Wrong amount keyed in"
                        value={data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                        aria-invalid={!!errors.notes}
                    />
                    <FieldError>{errors.notes}</FieldError>
                </Field>
            )}
            {wholeTrip && (
                <PaymentQuoteError
                    error={quote?.error}
                    failed={failed}
                    onRetry={retry}
                />
            )}
            {wholeTrip && isQuoted(quote) && (
                <dl className="flex flex-col gap-1 rounded-lg bg-muted px-3 py-2 text-sm">
                    {quote.shares.map((share) => (
                        <ShareLine
                            key={share.reference}
                            share={share}
                            detail="left"
                            detailAmount={share.left}
                            currency={currency}
                        />
                    ))}
                    <QuoteLine
                        label="Total to refund"
                        amount={quote.total}
                        currency={currency}
                        strong
                    />
                </dl>
            )}
        </FormOverlay>
    );
}

/**
 * Gives money back from a payment. The amount defaults to what is left to refund. The money goes back to the payment's
 * own method; a user with `payment.refund-other-method` can pick another one and must give a reason. The method surcharge is not
 * refunded: reverse that charge on its own when the fee must go too. A share of a whole trip payment starts on the whole
 * payment and shows the part of each stay, or refunds this stay's share only.
 */
export function RefundPaymentSheet({
    owner,
    folioId,
    row,
    currency,
    canOtherMethod,
    options,
    onClose,
}: {
    owner: FolioOwner;
    folioId: number;
    row: Row | null;
    currency: App.Data.Property.CurrencyData | null;
    canOtherMethod: boolean;
    options?: App.Data.Payments.PaymentFormOptionsData;
    onClose: () => void;
}) {
    const open = row !== null;
    const kept = useRetainedValue(row);
    const fresh = useFreshOnOpen(open);

    if (kept === null) {
        return null;
    }

    return (
        <RefundForm
            key={`${kept.lineId}-${fresh}`}
            open={open}
            onClose={onClose}
            owner={owner}
            folioId={folioId}
            row={kept}
            currency={currency}
            canOtherMethod={canOtherMethod}
            options={options}
        />
    );
}
