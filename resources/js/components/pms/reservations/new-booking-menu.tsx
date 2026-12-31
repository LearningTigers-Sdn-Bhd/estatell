import { Link } from '@inertiajs/react';
import { ChevronDown, Plus } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { importMethod, newMethod, walkIn } from '@/routes/reservations';
import { create as newPackage } from '@/routes/reservations/package';

type MenuOptions = {
    canImport?: boolean;
    offersTrips?: boolean;
    /** The view that shows the menu, so the form links back to it. Without it the form goes back to Reservations. */
    back?: 'timeline';
};

/**
 * The New menu of the Reservations list and the Timeline: a booking taken ahead, a trip across lodges (when the lodge is
 * in a group or a package has an itinerary), a walk-in at the desk, or (Reservations only, with `folio.manual`) an
 * import of the arrival list from the old PMS.
 */
export function NewBookingMenu({
    iconOnlyOnPhones = false,
    ...options
}: MenuOptions & {
    /** Below `sm` the button shows only the plus icon, for a crowded toolbar. */
    iconOnlyOnPhones?: boolean;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label={iconOnlyOnPhones ? 'New' : undefined}
                className={buttonVariants()}
            >
                <Plus data-icon="inline-start" />
                <span className={cn(iconOnlyOnPhones && 'max-sm:hidden')}>
                    New
                </span>
                <ChevronDown
                    data-icon="inline-end"
                    className={cn(iconOnlyOnPhones && 'max-sm:hidden')}
                />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <NewBookingItems {...options} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** Its own component, so the links read the view's address when the menu opens and carry its current filters. */
function NewBookingItems({
    canImport = false,
    offersTrips = false,
    back,
}: MenuOptions) {
    const query =
        back === undefined
            ? undefined
            : {
                  back,
                  back_query: globalThis.location.search.replace(/^\?/, ''),
              };

    return (
        <>
            <DropdownMenuItem
                render={<Link href={newMethod.url(undefined, { query })} />}
            >
                New booking
            </DropdownMenuItem>
            {offersTrips && (
                <DropdownMenuItem
                    render={
                        <Link href={newPackage.url(undefined, { query })} />
                    }
                >
                    Trip
                </DropdownMenuItem>
            )}
            <DropdownMenuItem
                render={<Link href={walkIn.url(undefined, { query })} />}
            >
                Walk-in
            </DropdownMenuItem>
            {canImport && (
                <DropdownMenuItem render={<Link href={importMethod.url()} />}>
                    Import arrivals
                </DropdownMenuItem>
            )}
        </>
    );
}
