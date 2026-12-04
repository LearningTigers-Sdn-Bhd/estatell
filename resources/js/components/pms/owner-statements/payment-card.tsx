import { useForm } from '@inertiajs/react';
import { DateText, formatDate } from '@/components/pms/date-text';
import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { MoneyInput } from '@/components/pms/money-input';
import { formatMoney } from '@/components/pms/money-text';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Field,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { update } from '@/routes/finance/owner-statements/payment';

type Option = { value: string; label: string; hidden?: boolean };

/**
 * Operator-side payment record for one owner statement: status, amount, date, method and bank reference. Only an
 * issued statement can be paid. The bank account is shown so the operator knows where to send the money.
 */
export function PaymentCard({
    unitOwner,
    month,
    payment,
    bank,
    statuses,
    methods,
    ownerAmount,
    currency,
    canManage,
    issued,
}: {
    unitOwner: number;
    month: string;
    payment: App.Data.OwnerStatements.OwnerPaymentData | null;
    bank: App.Data.OwnerStatements.OwnerBankAccountData | null;
    statuses: Option[];
    methods: Option[];
    ownerAmount: string;
    currency: App.Data.Property.CurrencyData | null;
    canManage: boolean;
    issued: boolean;
}) {
    const form = useForm({
        status: payment?.status ?? 'pending',
        amount: payment?.amount ?? '',
        paid_on: payment?.paidOn ?? '',
        method: payment?.method ?? '',
        reference: payment?.reference ?? '',
        note: payment?.note ?? '',
    });
    const needsPayment =
        form.data.status === 'paid' || form.data.status === 'partial';
    // A negative owner amount means the owner owes the operator, so the money moves the other way.
    const ownerOwes = ownerAmount.startsWith('-');
    const today = new Date().toLocaleDateString('en-CA');

    return (
        <Card>
            <CardHeader className="flex-row items-center justify-between gap-2">
                <CardTitle>
                    {ownerOwes ? 'Settlement from owner' : 'Payment to owner'}
                </CardTitle>
                {payment && <StatusBadge status={payment.badge} />}
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {!ownerOwes &&
                    (bank ? (
                        <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                            <dt className="text-muted-foreground">Pay to</dt>
                            <dd>{bank.bankName}</dd>
                            <dt className="text-muted-foreground">
                                Account name
                            </dt>
                            <dd>{bank.accountName}</dd>
                            <dt className="text-muted-foreground">
                                Account no.
                            </dt>
                            <dd className="tabular-nums">
                                {bank.accountNumber}
                            </dd>
                            {bank.swiftCode && (
                                <>
                                    <dt className="text-muted-foreground">
                                        SWIFT
                                    </dt>
                                    <dd>{bank.swiftCode}</dd>
                                </>
                            )}
                        </dl>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            No bank details yet. Add them in Settings › Unit
                            owners, or the owner can add them in the owner
                            portal.
                        </p>
                    ))}
                {payment?.status === 'reported' && (
                    <p className="rounded-md bg-info/10 px-3 py-2 text-sm text-info">
                        The owner says they paid
                        {payment.amount
                            ? ` ${formatMoney(payment.amount, currency)}`
                            : ''}
                        {payment.paidOn
                            ? ` on ${formatDate(payment.paidOn)}`
                            : ''}
                        {payment.reference ? ` (ref ${payment.reference})` : ''}
                        . Check your bank, then set Paid.
                    </p>
                )}
                {!issued ? (
                    <p className="text-sm text-muted-foreground">
                        Issue the statement to record a payment.
                    </p>
                ) : canManage ? (
                    <form
                        className="flex flex-col gap-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.put(update.url({ unitOwner, month }), {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <FieldGroup>
                            <Field data-invalid={!!form.errors.status}>
                                <FieldLabel htmlFor="payment-status">
                                    Status
                                </FieldLabel>
                                <EnumSelect
                                    id="payment-status"
                                    options={statuses}
                                    value={form.data.status}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'status',
                                            value as typeof form.data.status,
                                        )
                                    }
                                />
                                <FieldError>{form.errors.status}</FieldError>
                            </Field>
                            <Field data-invalid={!!form.errors.amount}>
                                <FieldLabel htmlFor="payment-amount">
                                    Amount {ownerOwes ? 'received' : 'paid'}
                                    {!needsPayment && ' (optional)'}
                                </FieldLabel>
                                <MoneyInput
                                    id="payment-amount"
                                    value={form.data.amount}
                                    onChange={(value) =>
                                        form.setData('amount', value)
                                    }
                                    currency={currency}
                                    placeholder={ownerAmount.replace(/^-/, '')}
                                    invalid={!!form.errors.amount}
                                />
                                <FieldError>{form.errors.amount}</FieldError>
                            </Field>
                            <Field data-invalid={!!form.errors.paid_on}>
                                <FieldLabel htmlFor="payment-paid-on">
                                    Date {ownerOwes ? 'received' : 'paid'}
                                    {!needsPayment && ' (optional)'}
                                </FieldLabel>
                                <DatePicker
                                    id="payment-paid-on"
                                    value={form.data.paid_on}
                                    onChange={(value) =>
                                        form.setData('paid_on', value)
                                    }
                                    max={today}
                                />
                                <FieldError>{form.errors.paid_on}</FieldError>
                            </Field>
                            <Field data-invalid={!!form.errors.method}>
                                <FieldLabel htmlFor="payment-method">
                                    Method
                                </FieldLabel>
                                <EnumSelect
                                    id="payment-method"
                                    options={methods}
                                    value={form.data.method}
                                    allLabel="Not set"
                                    onValueChange={(value) =>
                                        form.setData(
                                            'method',
                                            value as typeof form.data.method,
                                        )
                                    }
                                />
                                <FieldError>{form.errors.method}</FieldError>
                            </Field>
                            <Field data-invalid={!!form.errors.reference}>
                                <FieldLabel htmlFor="payment-reference">
                                    Payment reference
                                </FieldLabel>
                                <Input
                                    id="payment-reference"
                                    value={form.data.reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'reference',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="off"
                                />
                                <FieldError>{form.errors.reference}</FieldError>
                            </Field>
                            <Field data-invalid={!!form.errors.note}>
                                <FieldLabel htmlFor="payment-note">
                                    Note
                                    {form.data.status === 'on_hold'
                                        ? ''
                                        : ' (optional)'}
                                </FieldLabel>
                                <Textarea
                                    id="payment-note"
                                    value={form.data.note}
                                    onChange={(event) =>
                                        form.setData('note', event.target.value)
                                    }
                                />
                                <FieldError>{form.errors.note}</FieldError>
                            </Field>
                        </FieldGroup>
                        <Button
                            type="submit"
                            disabled={form.processing || !form.isDirty}
                            className="self-start"
                        >
                            {form.processing && (
                                <Spinner data-icon="inline-start" />
                            )}
                            Save payment
                        </Button>
                    </form>
                ) : (
                    payment && (
                        <p className="text-sm">
                            {payment.reference && (
                                <>Ref {payment.reference} · </>
                            )}
                            <DateText date={payment.paidOn} />
                        </p>
                    )
                )}
            </CardContent>
        </Card>
    );
}
