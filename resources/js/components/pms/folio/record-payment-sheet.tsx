import { useForm } from '@inertiajs/react';
import { BedDouble, Route, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import { SearchableSelect } from '@/components/pms/searchable-select';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { PaymentQuoteError } from '@/components/pms/payment-quote-error';
import { isQuoted, usePaymentQuote } from '@/components/pms/use-payment-quote';
import { PaymentQuoteSummary } from '@/components/pms/payment-quote-summary';
import { ReceivedOnField } from '@/components/pms/received-on-field';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import {
    quote as tripQuote,
    store as storeOnTrip,
} from '@/routes/reservations/trip/payments';
import { store as storeOnUnit } from '@/routes/reservations/units/payments';
import { folioRoutes } from '@/components/pms/folio/folio-owner';
import type { FolioOwner } from '@/components/pms/folio/folio-owner';

/** The fields of a folio the Sheet reads, so a page that has only these (the group check-out) can open it. */
type Folio = Pick<
    App.Data.Folio.FolioData,
    | 'key'
    | 'name'
    | 'balance'
    | 'paymentUnitId'
    | 'paymentPurposes'
    | 'defaultPaymentPurpose'
> &
    Partial<
        Pick<
            App.Data.Folio.FolioData,
            'paymentCreditWarning' | 'tripPaymentStart'
        >
    >;
type Options = App.Data.Payments.PaymentFormOptionsData;
type Scope = App.Enums.TripPaymentScope;

/** Cents of a typed amount, for the display comparison only. The server checks the amount. */
function cents(amount: string): number {
    const value = Number(amount.replace(/[,\s]/g, ''));

    return Number.isFinite(value) ? Math.round(value * 100) : 0;
}

/**
 * Warns that the part of the amount above what this folio owes stays here as credit, and, when other folios of the
 * booking still owe, how much. It never blocks the payment: an agent may pay ahead on purpose.
 */
function CreditWarning({
    warning,
    folioName,
    amount,
    currency,
}: {
    warning: App.Data.Folio.PaymentCreditWarningData;
    folioName: string;
    amount: string;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const extra = cents(amount) - cents(warning.owes);

    if (extra <= 0) {
        return null;
    }

    return (
        <Alert>
            <TriangleAlert className="text-warning" />
            <AlertDescription>
                <p>
                    {folioName} owes{' '}
                    <MoneyText amount={warning.owes} currency={currency} />. The
                    other{' '}
                    <MoneyText
                        amount={(extra / 100).toFixed(2)}
                        currency={currency}
                    />{' '}
                    stays here as credit.
                </p>
                {warning.othersCount > 0 && (
                    <p>
                        {warning.othersLabel ??
                            `${warning.othersCount} other folios`}{' '}
                        still {warning.othersCount === 1 ? 'owes' : 'owe'}{' '}
                        <MoneyText
                            amount={warning.othersTotal}
                            currency={currency}
                        />
                        . Record their part on those folios, or move the credit
                        later with Move credit.
                    </p>
                )}
            </AlertDescription>
        </Alert>
    );
}

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    owner: FolioOwner;
    folio: Folio;
    options?: Options;
    /** What pays every stay of the trip in full, for a folio that asks what the payment pays for. */
    tripAmountToPay?: string | null;
    currency: App.Data.Property.CurrencyData | null;
};

/** The other lodges cannot take Old system or OTA collected money, so a trip payment leaves those methods out. */
function methodsFor(
    methods: Options['methods'],
    wholeTrip: boolean,
): Options['methods'] {
    return wholeTrip
        ? methods.filter((one) => !one.isOldSystem && !one.isOtaCollected)
        : methods;
}

function RecordPaymentForm({
    open,
    onOpenChange,
    owner,
    folio,
    options = { methods: [], businessDate: null },
    tripAmountToPay = null,
    currency,
    loading,
}: Props & { loading: boolean }) {
    useFormOptions(open, !loading, 'paymentOptions');

    const [key] = useState(() => crypto.randomUUID());
    const [scope, setScope] = useState<Scope>(
        folio.tripPaymentStart ?? 'this_stay',
    );
    const wholeTrip = scope === 'whole_trip';
    const methods = methodsFor(options.methods, wholeTrip);
    const startAmount = (of: Scope): string => {
        const owed = of === 'whole_trip' ? tripAmountToPay : folio.balance;

        return owed !== null && Number(owed) > 0 ? owed : '';
    };
    const form = useForm({
        payment_method_id: String(methods[0]?.id ?? ''),
        purpose: folio.defaultPaymentPurpose ?? '',
        amount: startAmount(scope),
        reference: '',
        service_date: options.businessDate ?? '',
        received_on: options.businessDate ?? '',
        notes: '',
    });
    const { data, errors } = form;

    // The options load after the Sheet opens, so the first render has no method or business date to default to.
    useEffect(() => {
        if (loading) {
            return;
        }

        form.setData((previous) => ({
            ...previous,
            payment_method_id:
                previous.payment_method_id || String(methods[0]?.id ?? ''),
            service_date: previous.service_date || options.businessDate || '',
            received_on: previous.received_on || options.businessDate || '',
        }));
        // Runs once, when the options arrive. Later changes are the user's.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [loading]);

    const method = methods.find(
        (one) => String(one.id) === data.payment_method_id,
    );
    const oldSystem = method?.isOldSystem === true;
    const needsReference = method?.requiresReference === true || oldSystem;
    const quoteUrl = wholeTrip
        ? tripQuote.url({ reservation: owner.id })
        : folioRoutes(owner).paymentQuote().url;
    const { quote, isCurrent, failed, retry } = usePaymentQuote<
        | App.Data.Payments.PaymentQuoteData
        | App.Data.Packages.TripPaymentQuoteData
    >(quoteUrl, data.payment_method_id, data.amount);

    /** Moves the amount along only while it is still the one the Sheet filled in. */
    const changeScope = (next: Scope) => {
        const offered = methodsFor(options.methods, next === 'whole_trip');

        setScope(next);
        form.setData((previous) => ({
            ...previous,
            amount:
                previous.amount === startAmount(scope)
                    ? startAmount(next)
                    : previous.amount,
            payment_method_id: offered.some(
                (one) => String(one.id) === previous.payment_method_id,
            )
                ? previous.payment_method_id
                : String(offered[0]?.id ?? ''),
        }));
    };

    const submit = () => {
        form.transform((values) => ({
            ...values,
            reference: needsReference || wholeTrip ? values.reference : '',
            service_date: oldSystem ? values.service_date : '',
            // An Old system payment is received on its old system date.
            received_on: oldSystem ? '' : values.received_on,
            idempotency_key: key,
        }));
        form.post(
            wholeTrip
                ? storeOnTrip.url({ reservation: owner.id })
                : folio.paymentUnitId !== null && owner.kind === 'reservation'
                  ? storeOnUnit.url({
                        reservation: owner.id,
                        unit: folio.paymentUnitId,
                    })
                  : folioRoutes(owner).payment(Number(folio.key)).url,
            {
                preserveScroll: true,
                except: KEEP_OPTIONS,
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    const ready = isQuoted(quote);

    return (
        <FormOverlay
            variant="sheet"
            dirty={
                data.reference !== '' ||
                data.notes !== '' ||
                data.amount !== startAmount(scope)
            }
            discardTitle="Discard this payment?"
            open={open}
            onOpenChange={onOpenChange}
            title="Record payment"
            description={`Money received for ${wholeTrip ? 'the whole trip' : folio.name}. A method surcharge is added to the total and posted as a charge.`}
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
            loading={loading}
        >
            {folio.tripPaymentStart && (
                <ChoiceCards
                    id="payment-pay-for"
                    legend="Pay for"
                    value={scope}
                    onValueChange={(value) => changeScope(value as Scope)}
                    choices={[
                        {
                            value: 'whole_trip',
                            label: 'Whole trip',
                            description: 'Shared by what each stay owes.',
                            icon: Route,
                        },
                        {
                            value: 'this_stay',
                            label: 'This stay only',
                            description: `All of it goes to ${folio.name}.`,
                            icon: BedDouble,
                        },
                    ]}
                />
            )}
            <Field data-invalid={!!errors.payment_method_id}>
                <FieldLabel htmlFor="payment-method">Method</FieldLabel>
                <SearchableSelect
                    id="payment-method"
                    options={methods.map((one) => ({
                        value: String(one.id),
                        label: one.name,
                    }))}
                    value={data.payment_method_id}
                    onValueChange={(value) =>
                        form.setData('payment_method_id', value)
                    }
                    invalid={!!errors.payment_method_id}
                    clearable={false}
                />
                <FieldError>{errors.payment_method_id}</FieldError>
            </Field>
            {!wholeTrip && folio.paymentPurposes.length > 1 && (
                <Field data-invalid={!!errors.purpose}>
                    <FieldLabel htmlFor="payment-purpose">Purpose</FieldLabel>
                    <EnumSelect
                        id="payment-purpose"
                        options={folio.paymentPurposes}
                        value={data.purpose}
                        onValueChange={(value) =>
                            form.setData('purpose', value)
                        }
                        aria-invalid={!!errors.purpose}
                    />
                    <FieldError>{errors.purpose}</FieldError>
                </Field>
            )}
            <Field data-invalid={!!errors.amount}>
                <FieldLabel htmlFor="payment-amount">Amount</FieldLabel>
                <MoneyInput
                    id="payment-amount"
                    value={data.amount}
                    onChange={(value) => form.setData('amount', value)}
                    currency={currency}
                    invalid={!!errors.amount}
                />
                <FieldError>{errors.amount}</FieldError>
            </Field>
            {!wholeTrip &&
                folio.paymentCreditWarning &&
                data.purpose !== 'security_deposit' && (
                    <CreditWarning
                        warning={folio.paymentCreditWarning}
                        folioName={folio.name}
                        amount={data.amount}
                        currency={currency}
                    />
                )}
            {!oldSystem && (
                <ReceivedOnField
                    id="payment-received-on"
                    value={data.received_on}
                    onChange={(value) => form.setData('received_on', value)}
                    businessDate={options.businessDate}
                    error={errors.received_on}
                />
            )}
            {oldSystem && (
                <Field data-invalid={!!errors.service_date}>
                    <FieldLabel htmlFor="payment-service-date">
                        Date paid in the old system
                    </FieldLabel>
                    <DatePicker
                        id="payment-service-date"
                        variant="dropdown"
                        value={data.service_date}
                        onChange={(value) =>
                            form.setData('service_date', value)
                        }
                        max={options.businessDate ?? undefined}
                        aria-invalid={!!errors.service_date}
                    />
                    <FieldError>{errors.service_date}</FieldError>
                </Field>
            )}
            {(needsReference || wholeTrip) && (
                <Field data-invalid={!!errors.reference}>
                    <FieldLabel htmlFor="payment-reference">
                        {oldSystem ? 'Old receipt number' : 'Reference'}
                        {!needsReference && ' (optional)'}
                    </FieldLabel>
                    <Input
                        id="payment-reference"
                        maxLength={100}
                        placeholder={
                            oldSystem ? 'e.g. OR-1203' : 'e.g. Visa ending 4242'
                        }
                        value={data.reference}
                        onChange={(event) =>
                            form.setData('reference', event.target.value)
                        }
                        aria-invalid={!!errors.reference}
                    />
                    <FieldError>{errors.reference}</FieldError>
                </Field>
            )}
            <Field data-invalid={!!errors.notes}>
                <FieldLabel htmlFor="payment-notes">Notes</FieldLabel>
                <Textarea
                    id="payment-notes"
                    maxLength={500}
                    rows={2}
                    value={data.notes}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                    aria-invalid={!!errors.notes}
                />
                <FieldError>{errors.notes}</FieldError>
            </Field>
            {oldSystem && (
                <p className="text-sm text-muted-foreground">
                    An advance tied to a booking goes on its folio. Money not
                    tied to a booking goes on the company.
                </p>
            )}
            <PaymentQuoteError
                error={quote?.error}
                failed={failed}
                onRetry={retry}
            />
            {ready && (
                <PaymentQuoteSummary
                    quote={quote}
                    trip={'shares' in quote ? quote : undefined}
                    currency={currency}
                />
            )}
        </FormOverlay>
    );
}

/**
 * Records a payment on an Open folio, or on a "not started" entry, which creates the unit's folio. The quote shows
 * the method's surcharge, its tax and the total to collect before the user confirms. On a stay of a trip, Pay for
 * chooses the whole trip (one payment shared by every stay, as in Pay the trip) or this stay only. A refusal shows in
 * the Sheet.
 */
export function RecordPaymentSheet(props: Props) {
    return (
        <RecordPaymentForm
            key={useFreshOnOpen(props.open)}
            {...props}
            loading={props.options === undefined}
        />
    );
}
