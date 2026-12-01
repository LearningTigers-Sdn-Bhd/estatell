import { Link, router } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { MoneyText } from '@/components/pms/money-text';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show } from '@/routes/finance/pos-orders';
import { resolve } from '@/routes/finance/pos-unapplied';

export type UnappliedPayment = {
    type: string;
    id: number;
    orderId: number;
    orderNumber: string | null;
    outletName: string;
    amount: string;
    reference: string;
    paidAt: string | null;
};

/** One short text and a button that takes a task off a Finance list. */
export function ResolveForm({
    url,
    field,
    label,
    placeholder,
    submitLabel,
    maxLength,
}: {
    url: string;
    field: string;
    label: string;
    placeholder: string;
    submitLabel: string;
    maxLength: number;
}) {
    const [value, setValue] = useState('');
    const [processing, setProcessing] = useState(false);

    return (
        <form
            className="flex gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                router.post(
                    url,
                    { [field]: value },
                    {
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                    },
                );
            }}
        >
            <Input
                aria-label={label}
                placeholder={placeholder}
                maxLength={maxLength}
                required
                value={value}
                onChange={(event) => setValue(event.target.value)}
            />
            <Button type="submit" variant="outline" disabled={processing}>
                {submitLabel}
            </Button>
        </form>
    );
}

function Row({
    payment,
    currency,
    canResolve,
}: {
    payment: UnappliedPayment;
    currency: App.Data.Property.CurrencyData | null;
    canResolve: boolean;
}) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-2">
            <span>
                <MoneyText amount={payment.amount} currency={currency} /> at{' '}
                {payment.outletName}, reference {payment.reference}.{' '}
                <Link
                    href={show.url({ order: payment.orderId })}
                    className="font-medium underline"
                >
                    {payment.orderNumber ?? 'View check'}
                </Link>
            </span>
            {canResolve && (
                <ResolveForm
                    url={resolve.url({
                        type: payment.type,
                        payment: payment.id,
                    })}
                    field="note"
                    label={`What was done about ${payment.reference}`}
                    placeholder="What was done"
                    submitLabel="Mark handled"
                    maxLength={200}
                />
            )}
        </li>
    );
}

/** Money Curlec took that no bill used. Staff refund it in the Curlec dashboard, then mark it handled. */
export function PosUnappliedPayments({
    payments,
    currency,
    canResolve,
}: {
    payments: UnappliedPayment[];
    currency: App.Data.Property.CurrencyData | null;
    canResolve: boolean;
}) {
    if (payments.length === 0) {
        return null;
    }

    return (
        <Alert variant="destructive">
            <TriangleAlert aria-hidden />
            <AlertTitle>
                {payments.length === 1
                    ? '1 payment was not applied to a bill'
                    : `${payments.length} payments were not applied to a bill`}
            </AlertTitle>
            <AlertDescription>
                <p>
                    Curlec took this money. Check the bill, refund the guest
                    from the Curlec dashboard, then mark it handled.
                </p>
                <ul className="flex w-full flex-col gap-3">
                    {payments.map((payment) => (
                        <Row
                            key={`${payment.type}-${payment.id}`}
                            payment={payment}
                            currency={currency}
                            canResolve={canResolve}
                        />
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
