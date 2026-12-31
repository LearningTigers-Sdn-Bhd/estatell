/** Who a booking made from the Timeline or the Activity Calendar belongs to. A walk-in gets a new non-room reservation. */
export type OwnerType = 'reservation' | 'event' | 'walk-in';

/** Next on the For step needs a picked reservation, a picked event, or the walk-in's name. */
export function forStepReady(
    type: OwnerType,
    reservationId: number | null,
    eventId: string,
    walkInName = '',
): boolean {
    if (type === 'walk-in') {
        return walkInName.trim() !== '';
    }

    return type === 'reservation' ? reservationId !== null : eventId !== '';
}

/** What a booking made from the Timeline or the Activity Calendar is for. */
export type BookingKind = 'activity' | 'tour';

type Session = { startsAt: string; endsAt: string };

/** Day tour is a choice when a tour runs on the facility asked for, or on any facility when none was. */
export function offersTours(
    tourFacilityIds: number[],
    facilityId: number | null,
): boolean {
    return facilityId === null
        ? tourFacilityIds.length > 0
        : tourFacilityIds.includes(facilityId);
}

/** The tours that run on the facility asked for, or every tour when none was. */
export function toursOn<Tour extends { facilityId: number }>(
    tours: Tour[],
    facilityId: number | null,
): Tour[] {
    return facilityId === null
        ? tours
        : tours.filter((tour) => tour.facilityId === facilityId);
}

/** The session a tour starts on: the one asked for when the tour has it, else its first. */
export function startSession<S extends Session>(
    sessions: S[],
    asked?: Session,
): S | undefined {
    return (
        sessions.find(
            (one) =>
                one.startsAt === asked?.startsAt && one.endsAt === asked.endsAt,
        ) ?? sessions[0]
    );
}
