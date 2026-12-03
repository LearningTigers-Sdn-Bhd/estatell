import { Compass, Plus } from 'lucide-react';
import { useState } from 'react';
import { BookFacilitySheet } from '@/components/pms/facilities/book-facility-sheet';
import { BookTourSheet } from '@/components/pms/facilities/book-tour-sheet';
import { CancelFacilityBookingDialog } from '@/components/pms/facilities/cancel-facility-booking-dialog';
import { FacilityBookingsTable } from '@/components/pms/facilities/facility-bookings-table';
import { Button } from '@/components/ui/button';

type Booking = App.Data.Facilities.FacilityBookingRowData;

/**
 * Reservation page, Activities & facilities tab: the reservation's bookings with Charge to, Book and each row's
 * Edit and Cancel. See docs/33-facilities/04-facility-bookings.md#reservation-activities--facilities-tab.
 */
export function ReservationFacilitiesTab({
    reservationId,
    bookings,
    canBook,
    canCreateFolio,
    facilities,
    tours = [],
    chargeToOptions,
    defaultChargeTo,
    defaultDate,
    canViewCompany,
    companies,
    currency,
}: {
    reservationId: number;
    bookings: Booking[];
    canBook: boolean;
    canCreateFolio: boolean;
    facilities: App.Data.Facilities.FacilityOptionData[];
    /** Day packages (tours) the reservation's company, or a guest, may book. */
    tours?: App.Data.Facilities.TourOptionData[];
    chargeToOptions: App.Data.Facilities.ChargeToOptionData[];
    defaultChargeTo: Record<string, string | null>;
    defaultDate: string;
    canViewCompany: boolean;
    companies?: App.Data.CityLedger.CompanyOptionData[];
    currency: App.Data.Property.CurrencyData | null;
}) {
    const [booking, setBooking] = useState(false);
    const [bookingTour, setBookingTour] = useState(false);
    const [editing, setEditing] = useState<Booking | null>(null);
    const [cancelling, setCancelling] = useState<Booking | null>(null);
    const canAdd = canBook && facilities.length > 0;

    return (
        <div className="flex flex-col gap-4">
            <div className="flex items-center justify-between gap-3 ps-3 pt-2">
                <h2 className="font-heading text-base font-medium">
                    Activities & facilities
                </h2>
                <div className="flex gap-2">
                    {canBook && tours.length > 0 && (
                        <Button
                            variant="outline"
                            onClick={() => setBookingTour(true)}
                        >
                            <Compass data-icon="inline-start" />
                            Book tour
                        </Button>
                    )}
                    {canAdd && (
                        <Button
                            variant="outline"
                            onClick={() => setBooking(true)}
                        >
                            <Plus data-icon="inline-start" />
                            Book
                        </Button>
                    )}
                </div>
            </div>

            <FacilityBookingsTable
                bookings={bookings}
                currency={currency}
                emptyDescription="Book an activity, the hall or a BBQ pit for this reservation."
                showChargeTo
                onEdit={setEditing}
                onCancel={setCancelling}
            />

            {canBook && (
                <BookFacilitySheet
                    open={booking || editing !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setBooking(false);
                            setEditing(null);
                        }
                    }}
                    owner={{
                        type: 'reservation',
                        id: reservationId,
                        defaultDate,
                        chargeToOptions,
                        defaultChargeTo,
                        canCreateFolio,
                        canViewCompany,
                        companies,
                    }}
                    facilities={facilities}
                    booking={editing ?? undefined}
                    currency={currency}
                />
            )}

            {canBook && tours.length > 0 && (
                <BookTourSheet
                    open={bookingTour}
                    onOpenChange={setBookingTour}
                    owner={{
                        type: 'reservation',
                        id: reservationId,
                        defaultDate,
                        chargeToOptions,
                    }}
                    tours={tours}
                    currency={currency}
                />
            )}

            <CancelFacilityBookingDialog
                booking={cancelling}
                onClose={() => setCancelling(null)}
            />
        </div>
    );
}
