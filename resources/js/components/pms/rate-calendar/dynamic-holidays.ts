import {
    MAX_PERCENT,
    MIN_PERCENT,
    numberOf,
} from '@/components/pms/rate-calendar/dynamic-tiers';

type Calendar = App.Data.Rates.DynamicRateCalendarData;

/** `date_id` is empty for every date of the calendar. `percent` is signed. */
export type HolidayRow = {
    calendar_id: string;
    date_id: string;
    percent: string;
};

export function toHolidayRows(
    holidays: App.Data.Rates.DynamicRateHolidayData[],
): HolidayRow[] {
    return holidays.map((holiday) => ({
        calendar_id: String(holiday.calendarId),
        date_id: holiday.dateId === null ? '' : String(holiday.dateId),
        percent: String(Number(holiday.percent)),
    }));
}

/**
 * The change on a night, with the name of the holiday it comes from, or null. The percent of a date wins over the one of
 * its calendar. With more dates on the night, the highest percent counts. The same rule as `DynamicRates` on the server.
 */
export function holidayAt(
    rows: HolidayRow[],
    calendars: Calendar[],
    night: string,
): { name: string; percent: number } | null {
    let highest: { name: string; percent: number } | null = null;

    for (const calendar of calendars) {
        const own = rows.filter(
            (row) => row.calendar_id === String(calendar.id),
        );

        for (const date of calendar.dates) {
            if (date.startsOn > night || date.endsOn < night) {
                continue;
            }

            const row =
                own.find((item) => item.date_id === String(date.id)) ??
                own.find((item) => item.date_id === '');
            const percent = row ? numberOf(row.percent) : null;

            if (
                percent !== null &&
                (highest === null || percent > highest.percent)
            ) {
                highest = { name: date.name, percent };
            }
        }
    }

    return highest;
}

/** The change by occupancy and the one of the holiday together, inside the limits. */
export function addPercents(occupancy: number, holiday: number): number {
    return Math.min(MAX_PERCENT, Math.max(MIN_PERCENT, occupancy + holiday));
}
