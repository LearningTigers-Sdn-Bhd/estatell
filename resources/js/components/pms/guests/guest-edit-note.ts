/**
 * What saving does to a picked guest that staff changed. A changed name may mean another person, so it says who is
 * renamed. `canChangeGuest` is false where the guest of the row cannot be swapped with Change guest.
 */
export function guestEditText(
    guestName: string,
    typedName: string,
    canChangeGuest = true,
): string {
    const typed = typedName.trim();

    if (typed === '' || typed === guestName) {
        return `Saving will update ${guestName}'s profile.`;
    }

    return `Saving will rename ${guestName} to ${typed}.${canChangeGuest ? ' For another person, use Change guest.' : ''}`;
}
