import { joinNames } from '@/lib/join-names';

/** Whether staff typed another name over a guest's name. */
export function guestRenamed(guestName: string, typedName: string): boolean {
    const typed = typedName.trim();

    return typed !== '' && typed !== guestName;
}

/**
 * What saving does to a guest picked from another property: a guest is added at this one. `updated` are the other
 * properties that get the details staff changed, or empty when nothing was changed.
 */
export function guestAddText(
    guestName: string,
    to: string,
    updated: string[] = [],
): string {
    const update =
        updated.length > 0
            ? ` and update the details at ${joinNames(updated)}`
            : '';

    return `Saving will add ${guestName} to ${to}${update}.`;
}

/**
 * What saving does to a picked guest that staff changed. `properties` are all the properties that change, this one
 * first, or empty for a guest that is not linked. A changed name may mean another person, so it says who is renamed.
 * `canChangeGuest` is false where the guest of the row cannot be swapped with Change guest.
 */
export function guestEditText(
    guestName: string,
    typedName: string,
    properties: string[] = [],
    canChangeGuest = true,
): string {
    const typed = typedName.trim();
    const at = properties.length > 0 ? ` at ${joinNames(properties)}` : '';

    if (!guestRenamed(guestName, typedName)) {
        return at === ''
            ? `Saving will update ${guestName}'s profile.`
            : `Saving will update ${guestName}${at}.`;
    }

    return `Saving will rename ${guestName} to ${typed}${at}.${canChangeGuest ? ' For another person, use Change guest.' : ''}`;
}

/** The note on the Details tab of a linked guest: what is copied, and what stays at this property. */
export function guestPageText(guestName: string, properties: string[]): string {
    return `Saving will update ${guestName} at ${joinNames(properties)}. Tags and blacklist change at ${properties[0]} only.`;
}

/** The properties a note is shared with: the name of one, or how many there are, because a list of names gets long. */
export function noteSharedWith(
    properties: string[],
    other: 'other ' | '' = '',
): string {
    return properties.length === 1
        ? properties[0]
        : `${properties.length} ${other}properties`;
}

/** The note on the ID document form of a linked guest. */
export function guestDocumentText(
    guestName: string,
    properties: string[],
): string {
    return `Saving will update ${guestName}'s ID at ${joinNames(properties)}. Scans change at ${properties[0]} only.`;
}
