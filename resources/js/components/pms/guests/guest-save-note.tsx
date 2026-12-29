import { TriangleAlert } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import {
    guestAddText,
    guestEditText,
    guestRenamed,
} from '@/components/pms/guests/guest-edit-note';
import { FieldDescription } from '@/components/ui/field';
import { useUpdatedProperties } from '@/hooks/use-updated-properties';

/**
 * Under a guest that staff changed in a form, or picked from another property: what saving does, and where. It is one
 * message. A changed name stands out and replaces the others, because it may be another person.
 */
export function GuestSaveNote({
    guest,
    typedName,
    adding = false,
    edited = true,
    canChangeGuest = true,
}: {
    guest: Pick<App.Data.Guests.GuestOptionData, 'fullName' | 'alsoUpdates'>;
    typedName: string;
    /** The guest was picked from another property, so saving adds the guest here. */
    adding?: boolean;
    /** False for a picked guest that staff did not change. */
    edited?: boolean;
    /** False where the guest of the row cannot be swapped with Change guest. */
    canChangeGuest?: boolean;
}) {
    const properties = useUpdatedProperties(guest.alsoUpdates);
    const { property } = usePage().props;
    const renamed = guestRenamed(guest.fullName, typedName);
    const text =
        adding && property && !renamed
            ? guestAddText(
                  guest.fullName,
                  property.name,
                  edited ? guest.alsoUpdates : [],
              )
            : guestEditText(
                  guest.fullName,
                  typedName,
                  properties,
                  canChangeGuest,
              );

    if (!renamed) {
        return <FieldDescription role="status">{text}</FieldDescription>;
    }

    return (
        <p
            role="status"
            className="flex items-start gap-2 text-sm font-medium text-foreground"
        >
            <TriangleAlert
                className="mt-0.5 size-4 shrink-0 text-warning"
                aria-hidden
            />
            {text}
        </p>
    );
}
