type Group = App.Data.Reservations.ReservationGroupData;

function counted(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

/**
 * The size of a whole group: "14 reservations", or for room rows "12 rooms · 20 adults · 4 children". Beds sold one by
 * one are named apart from rooms, and a zero is left out next to another number.
 */
export function groupSummary(
    group: Pick<Group, 'reservations' | 'rooms'>,
): string {
    if (group.rooms === null) {
        return counted(group.reservations ?? 0, 'reservation', 'reservations');
    }

    const { rooms, beds, adults, children } = group.rooms;

    return [
        (rooms > 0 || beds === 0) && counted(rooms, 'room', 'rooms'),
        beds > 0 && counted(beds, 'bed', 'beds'),
        adults > 0 && counted(adults, 'adult', 'adults'),
        children > 0 && counted(children, 'child', 'children'),
    ]
        .filter(Boolean)
        .join(' · ');
}
