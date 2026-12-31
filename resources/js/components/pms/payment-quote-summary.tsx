import type { ReactNode } from 'react';
import { MoneyText } from '@/components/pms/money-text';

type Currency = App.Data.Property.CurrencyData | null;

export function QuoteLine({
    label,
    amount,
    currency,
    strong = false,
}: {
    label: ReactNode;
    amount: string;
    currency: Currency;
    strong?: boolean;
}) {
    return (
        <div className="flex justify-between gap-4">
            <dt className={strong ? 'font-medium' : 'text-muted-foreground'}>
                {label}
            </dt>
            <dd className={strong ? 'font-medium' : undefined}>
                <MoneyText amount={amount} currency={currency} />
            </dd>
        </div>
    );
}

/** One stay's part of a trip payment or refund, with what it owes or has left under its name. */
export function ShareLine({
    share,
    detail,
    detailAmount,
    currency,
}: {
    share: { propertyName: string; reference: string; amount: string };
    detail?: string;
    detailAmount?: string;
    currency: Currency;
}) {
    return (
        <QuoteLine
            label={
                <span className="flex flex-col">
                    <span className="text-foreground">
                        {share.propertyName}
                    </span>
                    <span>
                        {share.reference}
                        {detail && detailAmount && (
                            <>
                                , {detail}{' '}
                                <MoneyText
                                    amount={detailAmount}
                                    currency={currency}
                                />
                            </>
                        )}
                    </span>
                </span>
            }
            amount={share.amount}
            currency={currency}
        />
    );
}

/**
 * What a payment comes to before it is recorded: the surcharge, its tax and the total to collect. A trip payment lists
 * the share of each stay first, and says where money above everything owed stays.
 */
export function PaymentQuoteSummary({
    quote,
    trip,
    currency,
}: {
    quote: App.Data.Payments.PaymentQuoteData;
    trip?: App.Data.Packages.TripPaymentQuoteData;
    currency: Currency;
}) {
    return (
        <dl className="flex flex-col gap-1 rounded-lg bg-muted px-3 py-2 text-sm">
            {trip?.shares.map((share) => (
                <ShareLine
                    key={share.reference}
                    share={share}
                    detail="owes"
                    detailAmount={share.owes}
                    currency={currency}
                />
            ))}
            {trip?.extra && (
                <div className="text-muted-foreground">
                    <MoneyText amount={trip.extra} currency={currency} /> is
                    more than the trip owes. It stays at{' '}
                    {trip.extraPropertyName} as credit.
                </div>
            )}
            {Number(quote.surcharge) > 0 && (
                <>
                    <QuoteLine
                        label="Surcharge"
                        amount={quote.surcharge ?? '0.00'}
                        currency={currency}
                    />
                    <QuoteLine
                        label="Tax on surcharge"
                        amount={quote.surchargeTax ?? '0.00'}
                        currency={currency}
                    />
                </>
            )}
            <QuoteLine
                label="Total to collect"
                amount={quote.total ?? '0.00'}
                currency={currency}
                strong
            />
        </dl>
    );
}
