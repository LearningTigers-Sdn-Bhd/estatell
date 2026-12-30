import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';

/**
 * The blacklist warnings of a picked guest, with the reasons: the one of this property first, then those of the
 * group's other properties. They never block the booking.
 */
export function GuestBlacklistAlerts({
    guest,
}: {
    guest: Pick<
        App.Data.Guests.GuestOptionData,
        'isBlacklisted' | 'profile' | 'blacklistedAt'
    >;
}) {
    return (
        <>
            {guest.isBlacklisted && (
                <Alert variant="destructive">
                    <TriangleAlert aria-hidden />
                    <AlertDescription>
                        This guest is blacklisted
                        {guest.profile.blacklistReason
                            ? `: "${guest.profile.blacklistReason}".`
                            : '.'}{' '}
                        You can still book them.
                    </AlertDescription>
                </Alert>
            )}
            {guest.blacklistedAt.map((place) => (
                <Alert key={place.propertyName} variant="destructive">
                    <TriangleAlert aria-hidden />
                    <AlertDescription>
                        Blacklisted at {place.propertyName}
                        {place.reason ? `: "${place.reason}".` : '.'} You can
                        still book them.
                    </AlertDescription>
                </Alert>
            ))}
        </>
    );
}
