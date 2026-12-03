import { Link } from '@inertiajs/react';
import { ChevronDown, Plus } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { importMethod, newMethod, walkIn } from '@/routes/reservations';
import { create as newPackage } from '@/routes/reservations/package';

/**
 * The New menu of the Reservations list: a booking taken ahead, a package across lodges (when a package has an
 * itinerary), a walk-in at the desk, or (with `folio.manual`) an import of the arrival list from the old PMS.
 */
export function NewBookingMenu({
    canImport = false,
    hasPackageItineraries = false,
}: {
    canImport?: boolean;
    hasPackageItineraries?: boolean;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger className={buttonVariants()}>
                <Plus data-icon="inline-start" />
                New
                <ChevronDown data-icon="inline-end" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem render={<Link href={newMethod.url()} />}>
                    New booking
                </DropdownMenuItem>
                {hasPackageItineraries && (
                    <DropdownMenuItem render={<Link href={newPackage.url()} />}>
                        Package booking
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem render={<Link href={walkIn.url()} />}>
                    Walk-in
                </DropdownMenuItem>
                {canImport && (
                    <DropdownMenuItem
                        render={<Link href={importMethod.url()} />}
                    >
                        Import arrivals
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
