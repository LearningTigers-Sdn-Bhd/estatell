import { Head, Link, router } from '@inertiajs/react';
import { BedSingle, ChevronLeft, ChevronRight } from 'lucide-react';
import { DatePicker } from '@/components/pms/date-picker';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { extraBeds as extraBedsPage } from '@/routes/front-desk';
import { addOns } from '@/routes/reservations';
import { index as typesIndex } from '@/routes/settings/extra-beds';

type Props = {
    from: string;
    today: string;
    /** The nights shown, `Y-m-d`. */
    nights: string[];
    stock: App.Data.ExtraBeds.ExtraBedStockRowData[];
    assignments: App.Data.ExtraBeds.ExtraBedAssignmentData[];
    canOpenReservation: boolean;
    canManageTypes: boolean;
};

function shiftDate(date: string, days: number): string {
    const next = new Date(`${date}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + days);

    return next.toISOString().slice(0, 10);
}

function dayParts(date: string): { weekday: string; day: string } {
    const value = new Date(`${date}T00:00:00Z`);
    const format = (options: Intl.DateTimeFormatOptions) =>
        value.toLocaleDateString('en-GB', { ...options, timeZone: 'UTC' });

    return {
        weekday: format({ weekday: 'short' }),
        day: format({ day: 'numeric', month: 'short' }),
    };
}

/**
 * Front desk › Extra beds: how many of each type are free on each of 14 nights, and which rooms and guests have them.
 */
export default function FrontDeskExtraBeds({
    from,
    today,
    nights,
    stock,
    assignments,
    canOpenReservation,
    canManageTypes,
}: Props) {
    const open = (date: string) =>
        router.get(extraBedsPage.url(), date === today ? {} : { date }, {
            preserveState: true,
            preserveScroll: true,
        });

    return (
        <>
            <Head title="Extra beds" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Extra beds"
                    description="How many are free each night, and which rooms have them."
                    actions={
                        <>
                            <Button
                                variant="outline"
                                size="icon"
                                aria-label="Previous 14 nights"
                                onClick={() =>
                                    open(shiftDate(from, -nights.length))
                                }
                            >
                                <ChevronLeft />
                            </Button>
                            <DatePicker
                                value={from}
                                onChange={(date) => open(date || today)}
                                className="w-40"
                            />
                            <Button
                                variant="outline"
                                size="icon"
                                aria-label="Next 14 nights"
                                onClick={() =>
                                    open(shiftDate(from, nights.length))
                                }
                            >
                                <ChevronRight />
                            </Button>
                            {from !== today && (
                                <Button
                                    variant="outline"
                                    onClick={() => open(today)}
                                >
                                    Today
                                </Button>
                            )}
                        </>
                    }
                />

                <section className="flex flex-col gap-3">
                    <h2 className="font-heading text-base font-medium">
                        Free each night
                    </h2>
                    <div className="overflow-auto rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Type</TableHead>
                                    <TableHead className="text-right">
                                        Total
                                    </TableHead>
                                    {nights.map((night) => {
                                        const { weekday, day } =
                                            dayParts(night);

                                        return (
                                            <TableHead
                                                key={night}
                                                className={cn(
                                                    'text-center tabular-nums',
                                                    night === today &&
                                                        'bg-muted',
                                                )}
                                            >
                                                <span className="flex flex-col py-1 leading-tight">
                                                    <span className="text-xs font-normal text-muted-foreground">
                                                        {weekday}
                                                    </span>
                                                    {day}
                                                </span>
                                            </TableHead>
                                        );
                                    })}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {stock.length === 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell colSpan={nights.length + 2}>
                                            <EmptyState
                                                icon={BedSingle}
                                                title="No extra beds yet"
                                                description="Add the types you own in Products › Extra beds."
                                                action={
                                                    canManageTypes ? (
                                                        <Link
                                                            href={typesIndex()}
                                                            className={buttonVariants(
                                                                {
                                                                    variant:
                                                                        'outline',
                                                                },
                                                            )}
                                                        >
                                                            Open Extra beds
                                                        </Link>
                                                    ) : undefined
                                                }
                                            />
                                        </TableCell>
                                    </TableRow>
                                )}
                                {stock.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-medium">
                                            {row.name}
                                            {!row.active && (
                                                <span className="font-normal text-muted-foreground">
                                                    {' '}
                                                    (off)
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.quantity}
                                        </TableCell>
                                        {row.free.map((free, index) => (
                                            <TableCell
                                                key={nights[index]}
                                                className={cn(
                                                    'text-center tabular-nums',
                                                    nights[index] === today &&
                                                        'bg-muted',
                                                    free === 0 &&
                                                        'font-medium text-destructive',
                                                )}
                                            >
                                                {free === 0 ? 'Full' : free}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </section>

                <section className="flex flex-col gap-3">
                    <h2 className="font-heading text-base font-medium">
                        In rooms
                    </h2>
                    <div className="overflow-auto rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Room</TableHead>
                                    <TableHead>Type</TableHead>
                                    <TableHead>Guest</TableHead>
                                    <TableHead>First night</TableHead>
                                    <TableHead>Take out on</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Reservation</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assignments.length === 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell colSpan={7}>
                                            <EmptyState
                                                icon={BedSingle}
                                                title="None in rooms"
                                                description="Add an extra bed on a reservation's Add-ons tab."
                                            />
                                        </TableCell>
                                    </TableRow>
                                )}
                                {assignments.map((bed) => (
                                    <TableRow key={bed.id}>
                                        <TableCell className="font-medium">
                                            {bed.room}
                                        </TableCell>
                                        <TableCell>{bed.name}</TableCell>
                                        <TableCell>
                                            {bed.guest ?? (
                                                <span className="text-muted-foreground">
                                                    Not set
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <DateText date={bed.startsOn} />
                                        </TableCell>
                                        <TableCell>
                                            <DateText date={bed.endsOn} />
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge status={bed.status} />
                                        </TableCell>
                                        <TableCell>
                                            {canOpenReservation ? (
                                                <Link
                                                    href={addOns.url({
                                                        reservation:
                                                            bed.reservationId,
                                                    })}
                                                    className="underline-offset-4 hover:underline"
                                                >
                                                    {bed.reference}
                                                </Link>
                                            ) : (
                                                bed.reference
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </section>
            </div>
        </>
    );
}

FrontDeskExtraBeds.layout = () => ({
    breadcrumbs: [{ title: 'Extra beds', href: extraBedsPage() }],
});
