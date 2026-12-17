import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { ActivityTripGroupData } from '@/components/pms/transfers/activity-trip-group';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { activityTrip } from '@/routes/transfers';

type Trip = App.Data.Transfers.ActivityTripData;

/** The session an activity trip request names: the activity, date and times. */
export function tripSessionFields(trip: Trip) {
    return {
        facility_id: trip.facilityId,
        date: trip.date,
        starts_at: trip.startsAt,
        ends_at: trip.endsAt,
    };
}

/**
 * Asks before taking an activity trip off its van ("Remove Sightseeing van 08:30 from Lodge van?"), then sends the
 * session with no van and driver to `transfers.activity-trip`. Open while `group` is set.
 * See docs/24-transportation/12-activity-trips.md.
 */
export function RemoveActivityTripDialog({
    group,
    onClose,
}: {
    group: ActivityTripGroupData | null;
    onClose: () => void;
}) {
    const [removing, setRemoving] = useState(false);

    const remove = () => {
        if (group === null) {
            return;
        }

        router.put(
            activityTrip.url(),
            {
                ...tripSessionFields(group.trip),
                transfer_vehicle_id: null,
                transfer_driver_id: null,
            },
            {
                preserveScroll: true,
                onStart: () => setRemoving(true),
                onFinish: () => {
                    setRemoving(false);
                    onClose();
                },
            },
        );
    };

    return (
        <AlertDialog
            open={group !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Remove {group?.trip.activity} {group?.trip.leavesAt}{' '}
                        from{' '}
                        {group?.vehicleLabel ?? group?.driverName ?? 'the van'}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        The trip moves back to No van yet. The activity bookings
                        stay the same.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Keep</AlertDialogCancel>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={removing}
                        focusableWhenDisabled
                        onClick={remove}
                    >
                        {removing && <Spinner data-icon="inline-start" />}
                        Remove
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
