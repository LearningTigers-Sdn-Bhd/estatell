import { Building2, Mail, Phone } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

type Guest = Pick<
    App.Data.Guests.GuestOptionData,
    'phoneLabel' | 'email' | 'propertyName'
>;

function ContactLine({ icon: Icon, text }: { icon: LucideIcon; text: string }) {
    return (
        <span className="flex min-w-0 items-center gap-1.5">
            <Icon aria-hidden className="size-3 shrink-0" />
            <span className="truncate">{text}</span>
        </span>
    );
}

/**
 * The phone, email and other property of a guest in a search list, each on its own line. A missing detail has no line.
 */
export function GuestContactLines({ guest }: { guest: Guest }) {
    return (
        <span className="flex min-w-0 flex-col text-xs text-muted-foreground">
            {guest.phoneLabel && (
                <ContactLine icon={Phone} text={guest.phoneLabel} />
            )}
            {guest.email && <ContactLine icon={Mail} text={guest.email} />}
            {!guest.phoneLabel && !guest.email && 'No contact details'}
            {guest.propertyName && (
                <ContactLine icon={Building2} text={guest.propertyName} />
            )}
        </span>
    );
}
