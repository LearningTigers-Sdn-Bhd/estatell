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
