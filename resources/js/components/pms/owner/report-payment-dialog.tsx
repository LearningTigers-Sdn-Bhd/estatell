import { useForm } from '@inertiajs/react';
import { DatePicker } from '@/components/pms/date-picker';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { payment as paymentRoute } from '@/routes/owner/statement';

/** The owner tells the operator they paid. It only records a claim: the operator confirms it. */
export function ReportPaymentDialog({
    propertyCode,
    month,
    amount,
    payment,
    currency,
    onClose,
}: {
    propertyCode: string;
    month: string;
    /** What the owner owes, as a positive amount. */
    amount: string;
    payment: App.Data.OwnerStatements.OwnerPaymentData | null;
    currency: App.Data.Property.CurrencyData | null;
    onClose: () => void;
}) {
    const form = useForm({
        amount: payment?.amount ?? amount,
        paid_on: payment?.paidOn ?? new Date().toLocaleDateString('en-CA'),
        reference: payment?.reference ?? '',
    });

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title="I've paid"
            description="Tell your operator you transferred the money. They check their bank and confirm it."
            errors={form.errors}
            onSubmit={() =>
                form.post(paymentRoute.url({ property: propertyCode, month }), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            submitLabel="Send to operator"
            processing={form.processing}
        >
            <Field data-invalid={!!form.errors.amount}>
                <FieldLabel htmlFor="report-amount">Amount you paid</FieldLabel>
                <MoneyInput
                    id="report-amount"
                    value={form.data.amount}
                    onChange={(value) => form.setData('amount', value)}
                    currency={currency}
                    invalid={!!form.errors.amount}
                />
                <FieldError>{form.errors.amount}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.paid_on}>
                <FieldLabel htmlFor="report-paid-on">Date you paid</FieldLabel>
                <DatePicker
                    id="report-paid-on"
                    value={form.data.paid_on}
                    onChange={(value) => form.setData('paid_on', value)}
                    max={new Date().toLocaleDateString('en-CA')}
                />
                <FieldError>{form.errors.paid_on}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.reference}>
                <FieldLabel htmlFor="report-reference">
                    Transfer reference (optional)
                </FieldLabel>
                <Input
                    id="report-reference"
                    value={form.data.reference}
                    onChange={(event) =>
                        form.setData('reference', event.target.value)
                    }
                    autoComplete="off"
                />
                <FieldDescription>
                    The reference on your bank receipt helps your operator find
                    it.
                </FieldDescription>
                <FieldError>{form.errors.reference}</FieldError>
            </Field>
        </FormOverlay>
    );
}
