import { Form, Link } from '@inertiajs/react';
import { Route, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/pms/date-text';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cancelLinked } from '@/routes/reservations/package';

type Package = App.Data.Packages.ReservationPackageData;
type Stay = App.Data.Packages.ReservationPackageStayData;

/**
 * The package a reservation is part of, on the reservation page: every stay in order. A stay at a lodge the user can
 * open links to that lodge's reservation. A stay whose nights overlap another stay's says so, so staff fix the dates.
 * A live partner stay at another lodge has **Cancel**, which cancels its rooms there with no fee after a confirm.
 */
export function ReservationPackageCard({
    value,
    reservationId,
}: {
    value: Package;
    reservationId: number;
}) {
    return (
        <section className="flex flex-col gap-2 rounded-lg border p-3">
            <h2 className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                <Route aria-hidden className="size-4" />
                Package
            </h2>
            <ol className="flex flex-col gap-1.5 text-sm">
                {value.stays.map((stay) => (
                    <li
                        key={`${stay.legOrder}-${stay.name}`}
                        className="flex flex-col"
                    >
                        <span className="flex flex-wrap items-center gap-1.5">
                            <span className="font-medium">{stay.name}</span>
                            {stay.isThis && (
                                <Badge variant="secondary">This booking</Badge>
                            )}
                            {stay.isThirdParty && (
                                <Badge variant="outline">Third-party</Badge>
                            )}
                            {stay.isCancelled && (
                                <Badge variant="destructive">Cancelled</Badge>
                            )}
                        </span>
                        <span className="flex flex-wrap items-center gap-1.5 text-muted-foreground">
                            <DateText date={stay.arrival} /> →{' '}
                            <DateText date={stay.departure} />
                            {stay.reference !== null &&
                                (stay.href !== null ? (
                                    <Link
                                        href={stay.href}
                                        className="text-foreground underline underline-offset-4"
                                    >
                                        {stay.reference}
                                    </Link>
                                ) : (
                                    <span>{stay.reference}</span>
                                ))}
                            {stay.confirmationNumber !== null && (
                                <span>Conf. {stay.confirmationNumber}</span>
                            )}
                            {stay.canCancel && (
                                <CancelLinkedStay
                                    stay={stay}
                                    reservationId={reservationId}
                                />
                            )}
                        </span>
                        {stay.overlaps && (
                            <span className="flex items-center gap-1.5 text-warning-text">
                                <TriangleAlert
                                    aria-hidden
                                    className="size-4 shrink-0 text-warning"
                                />
                                Dates overlap another stay in this package
                            </span>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}

/** Cancel a linked partner stay at its own lodge, after a confirm. */
function CancelLinkedStay({
    stay,
    reservationId,
}: {
    stay: Stay;
    reservationId: number;
}) {
    const [open, setOpen] = useState(false);

    return (
        <AlertDialog open={open} onOpenChange={setOpen}>
            <AlertDialogTrigger
                render={
                    <Button variant="ghost" size="xs" className="ms-auto" />
                }
            >
                Cancel
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Cancel {stay.reference} at {stay.name}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        Its confirmed rooms are cancelled at {stay.name}, with
                        no fee: the stay is 0.00 in the package. This booking is
                        not changed.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...cancelLinked.form({ reservation: reservationId })}
                    transform={(data) => ({
                        ...data,
                        linked_reservation_id: stay.reservationId,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing }) => (
                        <AlertDialogFooter>
                            <AlertDialogCancel>Keep it</AlertDialogCancel>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                {processing && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Cancel stay
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
