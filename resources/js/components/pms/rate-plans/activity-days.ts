/**
 * The package Activities tab shows one card per activity with the stay days picked as chips, while the server keeps one
 * row per activity and day (`rate_plan_activities`). These helpers turn the saved rows into cards and back.
 * See docs/09-packages/03-package-activities.md#settings.
 */

type Activity = App.Data.Rates.RatePlanActivityData;

/** One picked day of an activity: its own session and whether the booking form ticks it. */
export type ActivityDay = {
    id: number | null;
    /** 0 is the arrival day. */
    dayOffset: number;
    /** '' is any session: staff pick it on the booking. */
    facility_session_id: string;
    is_default_selected: boolean;
};

export type ActivityCard = {
    /** A key for React that stays while the card's days change. */
    key: string;
    facility_id: string;
    days: ActivityDay[];
};

export type ActivityRow = {
    id: number | null;
    facility_id: string;
    facility_session_id: string | null;
    day_offset: number;
    is_default_selected: boolean;
};

/**
 * Groups the saved rows by activity, in their saved order. An activity that is twice on one day (two sessions the same
 * day) gets a second card, so no row is lost.
 */
export function activityCards(activities: Activity[]): ActivityCard[] {
    const cards: ActivityCard[] = [];

    for (const activity of activities) {
        const facilityId = String(activity.facilityId);
        const day: ActivityDay = {
            id: activity.id,
            dayOffset: activity.dayOffset,
            facility_session_id:
                activity.facilitySessionId === null
                    ? ''
                    : String(activity.facilitySessionId),
            is_default_selected: activity.isDefaultSelected,
        };
        const card = cards.find(
            (candidate) =>
                candidate.facility_id === facilityId &&
                !candidate.days.some(
                    (existing) => existing.dayOffset === day.dayOffset,
                ),
        );

        if (card) {
            card.days = sortDays([...card.days, day]);
        } else {
            cards.push({
                key: `saved-${activity.id}`,
                facility_id: facilityId,
                days: [day],
            });
        }
    }

    return cards;
}

/** The rows to save: card by card, each card's days from the earliest. A card with no day saves nothing. */
export function activityRows(cards: ActivityCard[]): ActivityRow[] {
    return cards.flatMap((card) =>
        sortDays(card.days).map((day) => ({
            id: day.id,
            facility_id: card.facility_id,
            facility_session_id: day.facility_session_id || null,
            day_offset: day.dayOffset,
            is_default_selected: day.is_default_selected,
        })),
    );
}

/**
 * Picks or unpicks a day. A day picked again gets the settings of the card's nearest earlier day (else the first), so
 * a cruise on days 2 and 3 needs its session set once; a new card's first day is any session, included.
 */
export function toggleDay(card: ActivityCard, dayOffset: number): ActivityCard {
    if (card.days.some((day) => day.dayOffset === dayOffset)) {
        return {
            ...card,
            days: card.days.filter((day) => day.dayOffset !== dayOffset),
        };
    }

    const like =
        [...sortDays(card.days)]
            .reverse()
            .find((day) => day.dayOffset < dayOffset) ?? card.days[0];

    return {
        ...card,
        days: sortDays([
            ...card.days,
            {
                id: null,
                dayOffset,
                facility_session_id: like?.facility_session_id ?? '',
                is_default_selected: like?.is_default_selected ?? true,
            },
        ]),
    };
}

/**
 * How many day chips to show: the arrival day to the departure day of a package with fixed nights (a 4-night package
 * has 5 days), and never fewer than the latest saved day. A package without fixed nights shows a week.
 */
export function dayCount(
    fixedNights: number | null,
    cards: ActivityCard[],
): number {
    const latest = Math.max(
        -1,
        ...cards.flatMap((card) => card.days.map((day) => day.dayOffset)),
    );

    return Math.max((fixedNights ?? 6) + 1, latest + 1);
}

/** "Arr" for the arrival day, "Dep" for the departure day of a fixed-nights package, else empty. */
export function dayHint(dayOffset: number, fixedNights: number | null): string {
    if (dayOffset === 0) {
        return 'Arr';
    }

    return fixedNights !== null && dayOffset === fixedNights ? 'Dep' : '';
}

/** For each saved row index, the card and day it came from, to put a server error on the right day. */
export function rowOwners(
    cards: ActivityCard[],
): { cardKey: string; dayOffset: number }[] {
    return cards.flatMap((card) =>
        sortDays(card.days).map((day) => ({
            cardKey: card.key,
            dayOffset: day.dayOffset,
        })),
    );
}

function sortDays(days: ActivityDay[]): ActivityDay[] {
    return [...days].sort((a, b) => a.dayOffset - b.dayOffset);
}
