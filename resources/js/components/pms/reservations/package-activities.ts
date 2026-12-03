import { addDays } from './booking-lines';
import type { BookingLine } from './booking-lines';

type Option = App.Data.Reservations.PackageActivityOptionData;

/** What staff changed on one suggested activity. A row with no choice uses the package's suggestion. */
export type ActivityChoice = {
    ticked: boolean;
    booking_date: string;
    /** A session id as text, or "" when the facility has no sessions and the times are typed. */
    session_id: string;
    starts_at: string;
    ends_at: string;
    quantity: string;
};

/** One row of the Activities tab: the suggestion and what will be sent. */
export type ActivityRow = { option: Option } & ActivityChoice;

/**
 * The Activities rows of the booking: every suggestion of a package plan picked on a line, once, in plan order. Each row
 * starts from the package (ticked or not, on arrival plus its day, at its session or the first one, one place per guest
 * for a per-person activity) and keeps what staff changed, by suggestion id. A day past the stay falls on the last day.
 */
export function activityRows(
    options: Option[],
    lines: Pick<BookingLine, 'rate_plan_id'>[],
    arrival: string,
    departure: string,
    seats: number,
    choices: Record<string, ActivityChoice>,
): ActivityRow[] {
    const planIds = new Set(lines.map((line) => line.rate_plan_id));

    return options
        .filter((option) => planIds.has(String(option.ratePlanId)))
        .map((option) => ({
            option,
            ...(choices[String(option.id)] ??
                suggestedChoice(option, arrival, departure, seats)),
        }));
}

/** The package's suggestion for one activity on this stay. */
export function suggestedChoice(
    option: Option,
    arrival: string,
    departure: string,
    seats: number,
): ActivityChoice {
    const session =
        option.sessions.find((item) => item.id === option.sessionId) ??
        option.sessions[0];
    const day = addDays(arrival, option.dayOffset);

    return {
        ticked: option.isDefaultSelected,
        booking_date: departure !== '' && day > departure ? departure : day,
        session_id: session ? String(session.id) : '',
        starts_at: session?.startsAt ?? '',
        ends_at: session?.endsAt ?? '',
        quantity: String(option.perPerson ? Math.max(1, seats) : 1),
    };
}

/** The ticked rows, as the booking request's `activities`. */
export function activitiesPayload(rows: ActivityRow[]) {
    return rows
        .filter((row) => row.ticked)
        .map((row) => ({
            facility_id: row.option.facilityId,
            booking_date: row.booking_date,
            starts_at: row.starts_at,
            ends_at: row.ends_at,
            quantity: row.quantity,
        }));
}
