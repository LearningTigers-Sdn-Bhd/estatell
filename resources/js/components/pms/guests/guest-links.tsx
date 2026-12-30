import { LinkGuestDialog } from '@/components/pms/guests/link-guest-dialog';
import { UnlinkGuestDialog } from '@/components/pms/guests/unlink-guest-dialog';
import { joinNames } from '@/lib/join-names';

/**
 * At the top of the Details tab: the other properties that have the guest, with Unlink, and the guests there who are
 * probably the same person, with Link. Nothing when there are none.
 */
export function GuestLinks({
    guest,
    linkedProperties,
    alsoUpdates,
    suggestions,
    canManage,
}: {
    guest: App.Data.Guests.GuestData;
    linkedProperties: string[];
    /** Empty while the group does not share guest profiles, so edits stay here. */
    alsoUpdates: string[];
    suggestions: App.Data.Guests.GuestLinkSuggestionData[];
    canManage: boolean;
}) {
    if (linkedProperties.length === 0 && suggestions.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-4">
            {linkedProperties.length > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3">
                    <div className="flex min-w-0 flex-col gap-1">
                        <span className="text-sm font-medium">
                            Linked with {joinNames(linkedProperties)}
                        </span>
                        <span className="text-xs text-muted-foreground">
                            {alsoUpdates.length > 0
                                ? 'A change to the details or the VIP mark is saved at every linked property.'
                                : 'Guest sharing is off, so changes stay at this property.'}
                        </span>
                    </div>
                    {canManage && (
                        <UnlinkGuestDialog
                            guest={guest}
                            linkedProperties={linkedProperties}
                        />
                    )}
                </div>
            )}
            {suggestions.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h2 className="text-sm font-medium text-muted-foreground">
                        Same guest at other properties
                    </h2>
                    <ul className="flex flex-col gap-2">
                        {suggestions.map((suggestion) => (
                            <li
                                key={suggestion.id}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3"
                            >
                                <div className="flex min-w-0 flex-col gap-1">
                                    <span className="text-sm font-medium">
                                        {suggestion.fullName} ·{' '}
                                        {suggestion.propertyName}
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {suggestion.reasons.join(', ')}
                                    </span>
                                </div>
                                <LinkGuestDialog
                                    guest={guest}
                                    linkedProperties={linkedProperties}
                                    suggestion={suggestion}
                                />
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}
