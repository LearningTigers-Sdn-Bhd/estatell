import { CalendarDays } from 'lucide-react';
import { MoneyText } from '@/components/pms/money-text';
import { StatusBadge } from '@/components/pms/status-badge';

const stayDates = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

export function StayList({
    stays,
    showAmounts,
    currency,
}: {
    stays: App.Data.UnitOwners.OwnerStayRowData[];
    showAmounts: boolean;
    currency: App.Data.Property.CurrencyData | null;
}) {
    return (
        <ul className="divide-y border-y text-sm">
            {stays.map((stay, index) => (
                <li
                    key={`${stay.roomNumber}-${stay.firstNight}-${index}`}
                    className="flex flex-col gap-2 py-4"
                >
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p className="font-semibold">
                                Unit {stay.roomNumber}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {stay.roomTypeName}
                            </p>
                        </div>
                        <StatusBadge status={stay.status} />
                    </div>
                    <p className="mt-1 flex items-center gap-2 font-medium tabular-nums">
                        <CalendarDays
                            aria-hidden
                            className="size-4 shrink-0 text-muted-foreground"
                        />
                        {stayDates.formatRange(
                            new Date(stay.firstNight + 'T00:00:00Z'),
                            new Date(stay.lastNight + 'T00:00:00Z'),
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        {stay.nights} {stay.nights === 1 ? 'night' : 'nights'} ·{' '}
                        {stay.guests}
                        {stay.source && <> · {stay.source}</>}
                    </p>
                    {showAmounts && (
                        <p className="mt-1 flex flex-wrap items-baseline justify-between gap-2 font-medium">
                            <span className="font-normal text-muted-foreground">
                                Room revenue
                            </span>
                            {stay.amount === null ? (
                                '—'
                            ) : (
                                <MoneyText
                                    amount={stay.amount}
                                    currency={currency}
                                />
                            )}
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}
