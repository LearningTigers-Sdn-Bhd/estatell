import { MoneyText } from '@/components/pms/money-text';

/**
 * The trip's money on the Trip card and in Pay the trip: total, paid, each credit and what is still due. A credit is money
 * on one booking that does not pay for another, so it has its own row: total less paid plus the credits is the balance due.
 */
export function TripMoneyRows({
    money,
    currency,
}: {
    money: App.Data.Packages.TripMoneyData;
    currency: App.Data.Property.CurrencyData | null;
}) {
    return (
        <dl className="grid grid-cols-[1fr_auto] gap-x-2 gap-y-1 text-sm">
            <dt className="text-muted-foreground">Trip total</dt>
            <dd className="text-end tabular-nums">
                <MoneyText amount={money.total} currency={currency} />
            </dd>
            <dt className="text-muted-foreground">Paid</dt>
            <dd className="text-end tabular-nums">
                <MoneyText amount={money.paid} currency={currency} />
            </dd>
            {money.credits.map((credit) => (
                <div
                    key={`${credit.name}-${credit.reference}`}
                    className="contents"
                >
                    <dt className="flex flex-col text-muted-foreground">
                        <span
                            className={
                                credit.isRefund
                                    ? 'text-warning-text'
                                    : undefined
                            }
                        >
                            {credit.isRefund ? 'To refund' : 'In credit'}
                        </span>
                        <span className="text-xs">
                            {credit.name} · {credit.reference}
                        </span>
                    </dt>
                    <dd className="text-end tabular-nums">
                        <MoneyText amount={credit.amount} currency={currency} />
                    </dd>
                </div>
            ))}
            <dt className="font-medium">Balance due</dt>
            <dd className="text-end font-medium tabular-nums">
                <MoneyText amount={money.amountToPay} currency={currency} />
            </dd>
        </dl>
    );
}
