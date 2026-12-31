import { Form, Link } from '@inertiajs/react';
import { FileText, Plus, Route, TriangleAlert } from 'lucide-react';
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
import { TripMoneyRows } from '@/components/pms/reservations/trip-money-rows';
import { cancelLinked } from '@/routes/reservations/package';
import { cancel as cancelDayTrip } from '@/routes/reservations/trip/day-trips';
import { settle as settleTrip } from '@/routes/reservations/trip';
import {
    reopen as reopenTripInvoice,
    show as showTripInvoice,
    store as issueTripInvoice,
} from '@/routes/reservations/trip/invoice';

type Package = App.Data.Packages.ReservationPackageData;
type Stay = App.Data.Packages.ReservationPackageStayData;

/**
 * The trip a reservation is part of, on the reservation page: every stay in order, at every lodge. A stay at a lodge the user can
 * open links to that lodge's reservation. A stay whose nights overlap another stay's says so, so staff fix the dates.
 * A live partner stay at another lodge has **Cancel**, which cancels its rooms there with no fee after a confirm.
 * **Add stay** opens Add stay to trip, and **Add day trip** a tour at a lodge where the guest does not stay. A trip of more than one stay shows its total, paid and balance, and
 * **Pay the trip**, and **Issue trip invoice**, or **Settle trip to City ledger** when the lead's folio is paid by an agent.
 */
export function ReservationPackageCard({
    value,
    reservationId,
    onAddStay,
    onAddDayTrip,
    money,
    currency,
    onPay,
    canInvoice = false,
    canReopenInvoice = false,
    canSettle = false,
}: {
    value: Package;
    reservationId: number;
    /** Opens Add stay to trip; unset when the user cannot add a stay. */
    onAddStay?: () => void;
    /** Opens Add day trip; unset when the page does not offer it. */
    onAddDayTrip?: () => void;
    /** The whole trip's total, paid and balance; null for a trip of one stay. */
    money?: App.Data.Packages.TripMoneyData | null;
    currency?: App.Data.Property.CurrencyData | null;
    /** Opens Pay the trip; unset when the user cannot record payments. */
    onPay?: () => void;
    /** The user may issue the trip invoice (`folio.close`). */
    canInvoice?: boolean;
    /** The user may reopen the trip invoice (`folio.reopen`). */
    canReopenInvoice?: boolean;
    /** The user may bill the trip to the agent (`city-ledger.invoice`). */
    canSettle?: boolean;
}) {
    return (
        <section className="flex flex-col gap-2 rounded-lg border p-3">
            <div className="flex items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                    <Route aria-hidden className="size-4" />
                    Trip
                </h2>
                <div className="flex flex-wrap justify-end gap-1">
                    {onAddStay && (
                        <Button variant="ghost" size="xs" onClick={onAddStay}>
                            <Plus data-icon="inline-start" />
                            Add stay
                        </Button>
                    )}
                    {onAddDayTrip && (
                        <Button
                            variant="ghost"
                            size="xs"
                            onClick={onAddDayTrip}
                        >
                            <Plus data-icon="inline-start" />
                            Add day trip
                        </Button>
                    )}
                </div>
            </div>
            <ol className="flex flex-col gap-1.5 text-sm">
                {value.stays.map((stay) => (
                    <li
                        key={`${stay.legOrder}-${stay.reference ?? stay.name}`}
                        className="flex flex-col"
                    >
                        <span className="flex flex-wrap items-center gap-1.5">
                            <span className="font-medium">{stay.name}</span>
                            {stay.isThis && (
                                <Badge variant="secondary">This booking</Badge>
                            )}
                            {stay.tourName !== null && (
                                <Badge variant="outline">Day trip</Badge>
                            )}
                            {stay.isThirdParty && (
                                <Badge variant="outline">Third-party</Badge>
                            )}
                            {stay.isCancelled && (
                                <Badge variant="destructive">Cancelled</Badge>
                            )}
                        </span>
                        {stay.tourName !== null && <span>{stay.tourName}</span>}
                        <span className="flex flex-wrap items-center gap-1.5 text-muted-foreground">
                            <DateText date={stay.arrival} />
                            {stay.departure !== stay.arrival && (
                                <>
                                    {' '}
                                    → <DateText date={stay.departure} />
                                </>
                            )}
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
                                Dates overlap another stay in this trip
                            </span>
                        )}
                    </li>
                ))}
            </ol>
            {money && (
                <div className="border-t pt-2">
                    <TripMoneyRows money={money} currency={currency ?? null} />
                </div>
            )}
            {money && onPay && Number(money.amountToPay) > 0 && (
                <Button variant="outline" size="sm" onClick={onPay}>
                    Pay the trip
                </Button>
            )}
            {money?.invoiced && (
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="text-muted-foreground">
                        {money.arInvoiceNumber
                            ? `Billed to the agent on invoice ${money.arInvoiceNumber}`
                            : `Trip invoice ${money.invoiceNumber}`}
                    </span>
                    <Button
                        variant="outline"
                        size="sm"
                        nativeButton={false}
                        render={
                            <a
                                href={showTripInvoice.url({
                                    reservation: reservationId,
                                })}
                                target="_blank"
                                rel="noreferrer"
                            />
                        }
                    >
                        <FileText />
                        Print
                    </Button>
                    {canReopenInvoice && !money.arInvoiceId && (
                        <Form
                            {...reopenTripInvoice.form({
                                reservation: reservationId,
                            })}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="ghost"
                                    size="sm"
                                    disabled={processing}
                                >
                                    Reopen
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            )}
            {money && !money.invoiced && money.billsAgent && canSettle && (
                <Form
                    {...settleTrip.form({ reservation: reservationId })}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            className="w-full"
                            disabled={processing}
                        >
                            Settle trip to City ledger
                        </Button>
                    )}
                </Form>
            )}
            {money && !money.invoiced && !money.billsAgent && canInvoice && (
                <Form
                    {...issueTripInvoice.form({ reservation: reservationId })}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            className="w-full"
                            disabled={processing || money.openFolios > 0}
                            focusableWhenDisabled
                            title={
                                money.openFolios > 0
                                    ? `Close every folio of the trip first (${money.openFolios} open).`
                                    : undefined
                            }
                        >
                            Issue trip invoice
                        </Button>
                    )}
                </Form>
            )}
        </section>
    );
}

/** Cancel a linked partner stay or a day trip at its own lodge, after a confirm. */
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
                        {stay.eventId !== null
                            ? `${stay.tourName} is cancelled and its places are free again. A charge already on its folio is reversed; money already paid stays there until it is refunded.`
                            : `Its confirmed rooms are cancelled at ${stay.name}, with no fee: the stay is 0.00 in the package. This booking is not changed.`}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...(stay.eventId !== null
                        ? cancelDayTrip.form({
                              reservation: reservationId,
                              event: stay.eventId,
                          })
                        : cancelLinked.form({ reservation: reservationId }))}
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
                                {stay.eventId !== null
                                    ? 'Cancel day trip'
                                    : 'Cancel stay'}
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
