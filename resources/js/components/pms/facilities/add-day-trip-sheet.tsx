import { BookTourSheet } from '@/components/pms/facilities/book-tour-sheet';
import { useFormOptions } from '@/components/pms/use-form-options';

/**
 * Add day trip on the reservation page: a tour at a lodge where the guest does not stay, on this reservation's trip. The
 * lodges, tours and party load when it opens. See docs/09-packages/04-cross-property-packages.md#day-trips.
 */
export function AddDayTripSheet({
    open,
    onOpenChange,
    reservationId,
    options,
    currency,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    options?: App.Data.Packages.AddDayTripOptionsData | null;
    currency: App.Data.Property.CurrencyData | null;
}) {
    useFormOptions(open, options !== undefined, 'addDayTripOptions');

    return (
        <BookTourSheet
            open={open}
            onOpenChange={onOpenChange}
            owner={{
                type: 'trip',
                reservationId,
                lodges: options?.lodges ?? null,
                defaultDate: options?.defaultDate ?? '',
                adults: options?.adults ?? 1,
                childAges: options?.childAges ?? [],
            }}
            currency={currency}
        />
    );
}
