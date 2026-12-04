import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { formatDate } from '@/components/pms/date-text';
import { formatMoney } from '@/components/pms/money-text';
import { StatusBadge } from '@/components/pms/status-badge';
import { cn } from '@/lib/utils';
import { bank } from '@/routes/owner';

type Payment = App.Data.OwnerStatements.OwnerPaymentData | null;

const pending: App.Data.Shared.BadgeData = {
    value: 'pending',
    label: 'Pending',
    tone: 'neutral',
};

const nothingDue: App.Data.Shared.BadgeData = {
    value: 'nothing_due',
    label: 'Nothing due',
    tone: 'neutral',
};

/** No payment row yet means nothing was recorded, which the owner sees as Pending. A zero statement has nothing to pay. */
export const paymentBadge = (payment: Payment, ownerAmount: string) =>
    payment?.badge ?? (Number(ownerAmount) === 0 ? nothingDue : pending);

/** One sentence that tells the owner where they stand. `owes` is true when the owner owes the operator. */
export function paymentHint(payment: Payment, ownerAmount: string): string {
    const owes = ownerAmount.startsWith('-');

    if (payment === null && Number(ownerAmount) === 0) {
        return 'There is nothing to pay for this month.';
    }

    switch (payment?.status ?? 'pending') {
        case 'processing':
            return 'Your operator is processing this payment.';
        case 'reported':
            return 'You told your operator you paid. Waiting for them to confirm.';
        case 'partial':
            return 'Part of this has been paid. The rest is still due.';
        case 'paid':
            return owes
                ? 'Settled. Thank you.'
                : 'Paid. The money should be in your account.';
        case 'on_hold':
            return payment?.note ?? 'This payment is on hold.';
        case 'failed':
            return 'The payment failed or was returned. Check your bank details and contact your operator.';
        default:
            return owes
                ? 'Please settle this amount with your operator.'
                : 'Your operator has not paid this statement yet.';
    }
}

const toneBox: Record<App.Enums.Tone, string> = {
    neutral: 'border-border bg-muted/40',
    info: 'border-info/30 bg-info/5',
    success: 'border-success/30 bg-success/5',
    warning: 'border-warning/40 bg-warning/5',
    danger: 'border-destructive/30 bg-destructive/5',
};

/** The big payment panel on a statement page: status, one-line meaning, and what was paid when and how. */
export function PaymentPanel({
    payment,
    ownerAmount,
    propertyCode,
    currency,
    action,
}: {
    payment: Payment;
    ownerAmount: string;
    propertyCode: string;
    currency: App.Data.Property.CurrencyData | null;
    /** A button under the hint, for example "I've paid". */
    action?: ReactNode;
}) {
    const owes = ownerAmount.startsWith('-');
    const badge = paymentBadge(payment, ownerAmount);
    const details: [string, string][] = payment
        ? [
              [
                  'Amount',
                  payment.amount ? formatMoney(payment.amount, currency) : '',
              ],
              ['Date', payment.paidOn ? formatDate(payment.paidOn) : ''],
              ['Method', payment.methodLabel ?? ''],
              ['Reference', payment.reference ?? ''],
          ].filter((row): row is [string, string] => row[1] !== '')
        : [];

    return (
        <section
            aria-label="Payment status"
            className={cn(
                'flex flex-wrap items-start justify-between gap-x-8 gap-y-4 rounded-lg border p-4',
                toneBox[badge.tone],
            )}
        >
            <div className="flex min-w-0 flex-col gap-2">
                <h3 className="text-sm font-medium">
                    {owes ? 'Settlement status' : 'Payment status'}
                </h3>
                <StatusBadge status={badge} size="lg" />
                <p className="max-w-md text-sm text-muted-foreground">
                    {paymentHint(payment, ownerAmount)}
                </p>
                {action}
                {payment?.status === 'failed' && (
                    <Link
                        href={bank({ property: propertyCode })}
                        className="w-fit text-sm font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Check your bank details
                    </Link>
                )}
            </div>
            {details.length > 0 && (
                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    {details.map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="font-medium tabular-nums">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
        </section>
    );
}
