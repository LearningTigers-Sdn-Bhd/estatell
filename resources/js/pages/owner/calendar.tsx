import { Head, Link } from '@inertiajs/react';
import { addMonths, format, parseISO } from 'date-fns';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { OwnerCalendarGrid } from '@/components/pms/owner-calendar/calendar-grid';
import { EmptyState } from '@/components/pms/empty-state';
import { PageHeader } from '@/components/pms/page-header';
import { buttonVariants } from '@/components/ui/button';
import { calendar } from '@/routes/owner';

export default function OwnerCalendar({
    propertyCode,
    month,
    days,
    rows,
    today,
    stateOptions,
    room,
}: {
    propertyCode: string;
    month: string;
    days: string[];
    rows: App.Data.UnitOwners.OwnerCalendarRowData[];
    today: string;
    stateOptions: { value: App.Enums.OwnerNightState; label: string }[];
    room: number | null;
}) {
    const displayed = parseISO(`${month}-01`);
    const current = parseISO(`${today.slice(0, 7)}-01`);
    const urlFor = (date: Date) =>
        calendar(
            { property: propertyCode },
            {
                query: { month: format(date, 'yyyy-MM'), room },
            },
        );

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
            <Head title="Calendar" />
            <PageHeader
                title="Calendar"
                description="Which of your units are booked, free or blocked each day."
                actions={
                    <div className="flex flex-wrap items-center gap-1">
                        {displayed > addMonths(current, -24) && (
                            <Link
                                href={urlFor(addMonths(displayed, -1))}
                                className={buttonVariants({
                                    variant: 'outline',
                                    size: 'icon',
                                })}
                                aria-label="Previous month"
                            >
                                <ChevronLeft aria-hidden />
                            </Link>
                        )}
                        <span className="min-w-32 text-center text-sm font-medium tabular-nums">
                            {format(displayed, 'MMMM yyyy')}
                        </span>
                        {displayed < addMonths(current, 12) && (
                            <Link
                                href={urlFor(addMonths(displayed, 1))}
                                className={buttonVariants({
                                    variant: 'outline',
                                    size: 'icon',
                                })}
                                aria-label="Next month"
                            >
                                <ChevronRight aria-hidden />
                            </Link>
                        )}
                        {displayed.getTime() !== current.getTime() && (
                            <Link
                                href={urlFor(current)}
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
                            >
                                This month
                            </Link>
                        )}
                    </div>
                }
            />
            {rows.length > 0 ? (
                <>
                    <OwnerCalendarGrid
                        days={days}
                        rows={rows}
                        today={today}
                        stateOptions={stateOptions}
                    />
                    <p className="text-xs text-muted-foreground">
                        Free means no booking is assigned to this unit yet.
                    </p>
                </>
            ) : (
                <EmptyState
                    icon={CalendarDays}
                    title="No owned units this month"
                    description="Units you own appear here for the dates covered by your ownership."
                />
            )}
        </div>
    );
}

OwnerCalendar.layout = (props: { propertyCode: string }) => ({
    breadcrumbs: [
        { title: 'Calendar', href: calendar({ property: props.propertyCode }) },
    ],
});
