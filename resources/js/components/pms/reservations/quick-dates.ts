import type { DatePreset, DateRangePreset } from '@/lib/date-presets';
import { shiftDate } from './reservation-query';
import type { ReservationFilters, StayFilter } from './reservation-query';

/** Dates counted from the business date, as a saved view keeps them. No offset is all dates; no span is open-ended. */
export type RelativeDates = {
    dateOffsetDays: number | null;
    dateSpanDays: number | null;
};

/** The quick dates of the stay filter, in the order shown. */
const STAY_QUICK_DATES: (RelativeDates & { label: string })[] = [
    { label: 'From today', dateOffsetDays: 0, dateSpanDays: null },
    { label: 'Today', dateOffsetDays: 0, dateSpanDays: 1 },
    { label: 'Tomorrow', dateOffsetDays: 1, dateSpanDays: 1 },
    { label: 'Next 7 days', dateOffsetDays: 0, dateSpanDays: 7 },
    { label: 'Next 30 days', dateOffsetDays: 0, dateSpanDays: 30 },
    { label: 'All dates', dateOffsetDays: null, dateSpanDays: null },
];

/** The first and last date of relative dates. An empty string is an open end, and two are all dates. */
export function datesFrom(
    businessDate: string,
    { dateOffsetDays, dateSpanDays }: RelativeDates,
): { from: string; to: string } {
    if (dateOffsetDays === null) {
        return { from: '', to: '' };
    }

    const from = shiftDate(businessDate, dateOffsetDays);

    return {
        from,
        to: dateSpanDays === null ? '' : shiftDate(from, dateSpanDays - 1),
    };
}

/** The quick dates of the stay filter. Today is the business date, not the clock. */
export function stayPresets(businessDate: string): DateRangePreset[] {
    return STAY_QUICK_DATES.map(({ label, ...dates }) => ({
        label,
        ...datesFrom(businessDate, dates),
    }));
}

/** The quick dates of an Arrivals or Departures view, which shows one day. */
export function dayPresets(businessDate: string): DatePreset[] {
    return [
        { label: 'Today', date: businessDate },
        { label: 'Tomorrow', date: shiftDate(businessDate, 1) },
    ];
}

/**
 * True when a view can save the dates on screen: its own, or a quick date. Other calendar dates are for the visit only,
 * because saved dates move with the business date. The server checks the same (`ReservationViewScreen`).
 */
export function canSaveDates(
    filters: Pick<ReservationFilters, 'day' | 'stay'>,
    businessDate: string,
    movementDate: string | null,
): boolean {
    if (movementDate !== null) {
        return (
            filters.day === '' ||
            dayPresets(businessDate).some(({ date }) => date === movementDate)
        );
    }

    const { mode, from, to } = filters.stay;

    return (
        mode === 'default' ||
        stayPresets(businessDate).some(
            (preset) =>
                preset.from === (from ?? '') && preset.to === (to ?? ''),
        )
    );
}

/** The stay filter of picked dates: the view's own when they match it, so the URL stays clean. */
export function pickedStay(
    from: string,
    to: string,
    businessDate: string,
    view: RelativeDates,
): StayFilter {
    const saved = datesFrom(businessDate, view);
    const dates = { from: from || null, to: to || null };

    if (from === saved.from && to === saved.to) {
        return { mode: 'default', ...dates };
    }

    return from === '' && to === ''
        ? { mode: 'all', ...dates }
        : { mode: 'custom', ...dates };
}

/** The `day` filter of a picked day: empty when it is the view's own day, or when the day was cleared. */
export function pickedDay(
    day: string,
    businessDate: string,
    view: RelativeDates,
): string {
    return day === shiftDate(businessDate, view.dateOffsetDays ?? 0) ? '' : day;
}
