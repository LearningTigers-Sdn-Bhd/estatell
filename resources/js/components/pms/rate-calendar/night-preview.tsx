import { formatAmount } from '@/components/pms/rate-calendar/calendar-model';
import {
    addPercents,
    holidayAt,
} from '@/components/pms/rate-calendar/dynamic-holidays';
import type { HolidayRow } from '@/components/pms/rate-calendar/dynamic-holidays';
import {
    changedPrice,
    percentAt,
    percentLabel,
} from '@/components/pms/rate-calendar/dynamic-tiers';
import type { TierRow } from '@/components/pms/rate-calendar/dynamic-tiers';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { formatBusinessDay } from '@/lib/business-date';
import { cn } from '@/lib/utils';

type Prices = App.Data.Rates.DynamicRatePricesData;

export const keyOf = (prices: Prices) =>
    `${prices.roomTypeId}-${prices.ratePlanId}`;

/**
 * What the form would sell the next nights at, before it is saved: the real occupancy of one room type on each
 * night and its saved price on one plan.
 */
export function NightPreview({
    nights,
    prices,
    shown,
    onShow,
    rows,
    holidays,
    calendars,
    on,
    currency,
}: {
    nights: App.Data.Rates.DynamicRateNightData[];
    /** Only the room types and plans the form has picked. */
    prices: Prices[];
    /** The one the nights are of. */
    shown: Prices | undefined;
    onShow: (key: string) => void;
    rows: TierRow[];
    holidays: HolidayRow[];
    calendars: App.Data.Rates.DynamicRateCalendarData[];
    on: boolean;
    currency: string;
}) {
    return (
        <section className="min-w-0 overflow-hidden rounded-xl border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-3 p-5 pb-4">
                <div className="flex flex-col gap-1">
                    <h2 className="text-base font-medium">
                        Next {nights.length} nights
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {on
                            ? `Prices in ${currency} at the current occupancy of the room type.`
                            : `Prices in ${currency} if you turn dynamic rates on.`}
                    </p>
                </div>
                {shown && (
                    <SearchableSelect
                        aria-label="Room type and rate plan to preview"
                        className="w-full sm:w-72"
                        options={prices.map((option) => ({
                            value: keyOf(option),
                            label: option.label,
                        }))}
                        value={keyOf(shown)}
                        onValueChange={onShow}
                        clearable={false}
                    />
                )}
            </div>
            <div className="overflow-x-auto border-t">
                <ol className="flex min-w-max divide-x">
                    {nights.map((night, index) => (
                        <Night
                            key={night.date}
                            date={night.date}
                            occupancy={
                                shown && night.occupancy[shown.roomTypeId]
                            }
                            tonight={index === 0}
                            saved={shown?.amounts[night.date]}
                            rows={rows}
                            holiday={holidayAt(holidays, calendars, night.date)}
                        />
                    ))}
                </ol>
            </div>
            {!shown && (
                <p className="border-t px-5 py-3 text-sm text-muted-foreground">
                    No saved prices on these nights for the picked rate plans
                    and room types.
                </p>
            )}
        </section>
    );
}

function Night({
    date,
    occupancy,
    tonight,
    saved,
    rows,
    holiday,
}: {
    date: string;
    /** Undefined while there is no room type to show. */
    occupancy: number | undefined;
    tonight: boolean;
    saved: string | undefined;
    rows: TierRow[];
    /** The holiday or event that changes the price of this night. */
    holiday: { name: string; percent: number } | null;
}) {
    const percent =
        occupancy === undefined
            ? 0
            : addPercents(percentAt(rows, occupancy), holiday?.percent ?? 0);
    const changed = saved !== undefined && percent !== 0;

    return (
        <li
            className={cn(
                'flex min-w-20 flex-1 flex-col items-center gap-2 px-2 py-3 text-center tabular-nums',
                changed && (percent > 0 ? 'bg-primary/10' : 'bg-info/10'),
            )}
        >
            <span
                className={cn(
                    'text-xs whitespace-nowrap text-muted-foreground',
                    tonight && 'font-medium text-foreground',
                )}
            >
                {tonight ? 'Tonight' : formatBusinessDay(date, 'short')}
            </span>
            <span className="text-base leading-none font-semibold">
                {saved === undefined ? (
                    <>
                        <span aria-hidden>–</span>
                        <span className="sr-only">No price</span>
                    </>
                ) : (
                    formatAmount(changedPrice(saved, percent))
                )}
            </span>
            <span className="h-4 text-xs text-muted-foreground">
                {changed && (
                    <>
                        <span className="sr-only">Saved rate </span>
                        <s>{formatAmount(saved)}</s> {percentLabel(percent)}
                    </>
                )}
            </span>
            {occupancy !== undefined && (
                <span className="flex w-full flex-col items-center gap-1 text-xs text-muted-foreground">
                    <span
                        aria-hidden
                        className="h-1 w-12 overflow-hidden rounded-full bg-foreground/10"
                    >
                        <span
                            className="block h-full rounded-full bg-foreground/50"
                            style={{ width: `${Math.min(occupancy, 100)}%` }}
                        />
                    </span>
                    <span>
                        {occupancy}%<span className="sr-only"> occupancy</span>
                    </span>
                </span>
            )}
            {holiday && (
                <span
                    className="max-w-20 truncate text-xs font-medium"
                    title={holiday.name}
                >
                    {holiday.name}
                </span>
            )}
        </li>
    );
}
