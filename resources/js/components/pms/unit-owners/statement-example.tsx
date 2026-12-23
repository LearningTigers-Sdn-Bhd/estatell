import { Calculator } from 'lucide-react';
import { MoneyText } from '@/components/pms/money-text';
import { AmountRow } from '@/components/pms/owner-statements/statement-amounts';
import { PanelHeading } from '@/components/pms/panel-heading';

/** What the saved settings do to one made-up booking. The server does the arithmetic. */
export function StatementExample({
    settings,
    currency,
}: {
    settings: App.Data.OwnerStatements.StatementSettingsData;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const { example, revenueBase } = settings;
    const ownerShare = Number(settings.defaultSharePercent);
    const operatorShare = Number((100 - ownerShare).toFixed(2));
    const money = (amount: string) => (
        <MoneyText amount={amount} currency={currency} />
    );
    const deducted = (amount: string) => <>−{money(amount)}</>;

    return (
        <section className="flex flex-col gap-4 pb-2">
            <PanelHeading
                icon={Calculator}
                title="How it splits"
                description="An example booking with your saved settings."
            />
            <div className="flex flex-col gap-4 px-2">
                <dl className="flex flex-col gap-2 text-sm">
                    <AmountRow
                        label="Room revenue"
                        value={money(example.roomRevenue)}
                    />
                    {example.sourceName !== null && (
                        <AmountRow
                            label={`${example.sourceName} commission (${Number(example.commissionPercent)}%)`}
                            value={deducted(example.commission)}
                        />
                    )}
                    <AmountRow
                        label="Property costs"
                        value={deducted(example.costs)}
                    />
                    <AmountRow
                        label="Left to share"
                        value={money(example.net)}
                        strong
                    />
                </dl>
                <dl className="grid grid-cols-2 gap-2">
                    <div className="flex min-w-0 flex-col gap-1 rounded-xl border border-primary bg-primary/5 p-3">
                        <dt className="text-sm text-muted-foreground">
                            Owner gets {ownerShare}%
                        </dt>
                        <dd className="text-lg font-semibold">
                            {money(example.ownerAmount)}
                        </dd>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1 rounded-xl border p-3">
                        <dt className="text-sm text-muted-foreground">
                            You keep {operatorShare}%
                        </dt>
                        <dd className="text-lg font-semibold">
                            {money(example.operatorAmount)}
                        </dd>
                    </div>
                </dl>
                <p className="text-sm text-muted-foreground">
                    {revenueBase === 'before_ota'
                        ? 'If the booking came from an OTA, you pay its commission from your part.'
                        : example.sourceName === null
                          ? 'No OTA source has a commission yet, so nothing is deducted.'
                          : 'Direct bookings have no commission to deduct.'}
                </p>
            </div>
        </section>
    );
}
