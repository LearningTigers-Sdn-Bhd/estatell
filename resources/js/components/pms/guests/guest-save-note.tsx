import { TriangleAlert } from 'lucide-react';
import {
    guestEditText,
    guestRenamed,
} from '@/components/pms/guests/guest-edit-note';
import { FieldDescription } from '@/components/ui/field';
import { useUpdatedProperties } from '@/hooks/use-updated-properties';

/** Under a guest that staff changed in a form: what saving does, and where. A changed name stands out. */
export function GuestSaveNote({
    guest,
    typedName,
    canChangeGuest = true,
}: {
    guest: Pick<App.Data.Guests.GuestOptionData, 'fullName' | 'alsoUpdates'>;
    typedName: string;
    /** False where the guest of the row cannot be swapped with Change guest. */
    canChangeGuest?: boolean;
}) {
    const properties = useUpdatedProperties(guest.alsoUpdates);
    const text = guestEditText(
        guest.fullName,
        typedName,
        properties,
        canChangeGuest,
    );

    if (!guestRenamed(guest.fullName, typedName)) {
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
