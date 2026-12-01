import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ListChecks, Tent } from 'lucide-react';
import { DatePicker } from '@/components/pms/date-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { assign, index } from '@/routes/activities';
import { facilityBookings } from '@/routes/reports';

type Slot = App.Data.Facilities.ActivitySlotData;
type Guide = App.Data.Facilities.FacilityGuideData;
type Boat = App.Data.Facilities.FacilityBoatData;

/** The Select value for "Not set". */
const NOT_SET = '';

/** A `Y-m-d` date moved by whole days, in UTC so it never shifts. */
function shiftDay(date: string, days: number): string {
    const value = new Date(`${date}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

/** The available items, plus the one already picked when it has since been turned off. */
function pickOptions(
    items: { id: number; label: string; active: boolean }[],
    pickedId: number | null,
): EnumOption[] {
    return [
        { value: NOT_SET, label: 'Not set' },
        ...items
            .filter((item) => item.active || item.id === pickedId)
            .map((item) => ({ value: String(item.id), label: item.label })),
    ];
}

/**
 * The Guide or Boat cell of one session. An activity that needs the crew gets the Select (or the name, without
 * `facilities.book`). One that does not shows "—", or the name of a pick made before the need was turned off, so
 * nothing assigned is hidden.
 */
function CrewCell({
    label,
    needed,
    canAssign,
    items,
    pickedId,
    className,
    onPick,
}: {
    label: string;
    needed: boolean;
    canAssign: boolean;
    items: { id: number; label: string; active: boolean }[];
    pickedId: number | null;
    className: string;
    onPick: (id: number | null) => void;
}) {
    const name = items.find((item) => item.id === pickedId)?.label;

    if (!needed || !canAssign) {
        return <>{name ?? (needed ? 'Not set' : '—')}</>;
    }

    return (
        <EnumSelect
            aria-label={label}
            className={className}
            options={pickOptions(items, pickedId)}
            value={pickedId === null ? NOT_SET : String(pickedId)}
            onValueChange={(value) =>
                onPick(value === NOT_SET ? null : Number(value))
            }
        />
    );
}

const slotKey = (slot: Slot) =>
    `${slot.facilityId}|${slot.startsAt}|${slot.endsAt}`;

/**
 * The Activity Calendar's Day view: every activity session of one date, by activity and start time, with the places
 * booked and the guide and boat of each. The Guide and Boat picks follow each activity's Needs a guide and Needs a boat;
 * a column hides when no session of the day needs it or has a pick. Participants opens the Facility bookings report
 * (the participant list) for the activity and date. See docs/33-facilities/07-activities.md#day-view.
 */
export default function ActivitiesIndex({
    date,
    today,
    slots,
    canAssign,
    canViewList,
    guides,
    boats,
}: {
    date: string;
    today: string;
    slots: Slot[];
    canAssign: boolean;
    canViewList: boolean;
    guides: Guide[];
    boats: Boat[];
}) {
    const visit = (next: string) =>
        router.get(
            index.url(undefined, { query: { date: next } }),
            {},
            { preserveScroll: true },
        );
    const guideItems = guides.map((guide) => ({
        id: guide.id,
        label: guide.name,
        active: guide.active,
    }));
    const boatItems = boats.map((boat) => ({
        id: boat.id,
        label:
            boat.seats === null
                ? boat.name
                : `${boat.name} · ${boat.seats} seats`,
        active: boat.active,
    }));
    const showGuide = slots.some(
        (slot) => slot.needsGuide || slot.guideId !== null,
    );
    const showBoat = slots.some(
        (slot) => slot.needsBoat || slot.boatId !== null,
    );

    const save = (slot: Slot, guideId: number | null, boatId: number | null) =>
        router
            .optimistic<{ slots: Slot[] }>((props) => ({
                slots: props.slots.map((item) =>
                    slotKey(item) === slotKey(slot)
                        ? {
                              ...item,
                              guideId,
                              boatId,
                              boatSeats:
                                  boats.find((boat) => boat.id === boatId)
                                      ?.seats ?? null,
                          }
                        : item,
                ),
            }))
            .put(
                assign.url({ facility: slot.facilityId }),
                {
                    date,
                    starts_at: slot.startsAt,
                    ends_at: slot.endsAt,
                    facility_guide_id: guideId,
                    facility_boat_id: boatId,
                },
                { preserveScroll: true },
            );

    const people = slots.reduce((sum, slot) => sum + slot.booked, 0);
    const booked = slots.filter((slot) => slot.bookings > 0).length;

    return (
        <>
            <Head title="Activities" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Activities"
                    description={
                        slots.length === 0
                            ? 'Activity sessions of the day, with their guide and boat.'
                            : `${booked} of ${slots.length} ${slots.length === 1 ? 'session' : 'sessions'} booked · ${people} ${people === 1 ? 'person' : 'people'}`
                    }
                    actions={
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Previous day"
                                onClick={() => visit(shiftDay(date, -1))}
                            >
                                <ChevronLeft />
                            </Button>
                            <DatePicker
                                value={date}
                                onChange={(next) => next && visit(next)}
                                className="w-auto"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Next day"
                                onClick={() => visit(shiftDay(date, 1))}
                            >
                                <ChevronRight />
                            </Button>
                            {date !== today && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => visit(today)}
                                >
                                    Today
                                </Button>
                            )}
                        </div>
                    }
                />

                {slots.length === 0 ? (
                    <EmptyState
                        icon={Tent}
                        title="No activity sessions on this day."
                        description="Add sessions in Settings › Activities, or book one for a guest."
                    />
                ) : (
                    <div className="overflow-auto rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Time</TableHead>
                                    <TableHead>Activity</TableHead>
                                    <TableHead className="text-right">
                                        Booked
                                    </TableHead>
                                    {showGuide && <TableHead>Guide</TableHead>}
                                    {showBoat && <TableHead>Boat</TableHead>}
                                    {canViewList && (
                                        <TableHead className="w-12">
                                            <span className="sr-only">
                                                Participants
                                            </span>
                                        </TableHead>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {slots.map((slot) => {
                                    const full = slot.booked > slot.capacity;
                                    const overBoat =
                                        slot.boatSeats !== null &&
                                        slot.booked > slot.boatSeats;

                                    return (
                                        <TableRow key={slotKey(slot)}>
                                            <TableCell className="font-medium tabular-nums">
                                                {slot.startsAt}–{slot.endsAt}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    {slot.facility}
                                                    {!slot.isSession && (
                                                        <Badge variant="outline">
                                                            Other time
                                                        </Badge>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex flex-col items-end">
                                                    <span
                                                        className={
                                                            full
                                                                ? 'font-medium text-warning tabular-nums'
                                                                : 'tabular-nums'
                                                        }
                                                    >
                                                        {slot.booked} /{' '}
                                                        {slot.capacity}{' '}
                                                        {slot.unit}
                                                    </span>
                                                    {overBoat && (
                                                        <span className="text-xs text-warning">
                                                            Boat seats{' '}
                                                            {slot.boatSeats}
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                            {showGuide && (
                                                <TableCell>
                                                    <CrewCell
                                                        label={`Guide for ${slot.facility} ${slot.startsAt}`}
                                                        needed={slot.needsGuide}
                                                        canAssign={canAssign}
                                                        items={guideItems}
                                                        pickedId={slot.guideId}
                                                        className="w-44"
                                                        onPick={(guideId) =>
                                                            save(
                                                                slot,
                                                                guideId,
                                                                slot.boatId,
                                                            )
                                                        }
                                                    />
                                                </TableCell>
                                            )}
                                            {showBoat && (
                                                <TableCell>
                                                    <CrewCell
                                                        label={`Boat for ${slot.facility} ${slot.startsAt}`}
                                                        needed={slot.needsBoat}
                                                        canAssign={canAssign}
                                                        items={boatItems}
                                                        pickedId={slot.boatId}
                                                        className="w-48"
                                                        onPick={(boatId) =>
                                                            save(
                                                                slot,
                                                                slot.guideId,
                                                                boatId,
                                                            )
                                                        }
                                                    />
                                                </TableCell>
                                            )}
                                            {canViewList && (
                                                <TableCell>
                                                    {slot.bookings > 0 && (
                                                        <Link
                                                            href={facilityBookings.url(
                                                                undefined,
                                                                {
                                                                    query: {
                                                                        from: date,
                                                                        to: date,
                                                                        facilities:
                                                                            String(
                                                                                slot.facilityId,
                                                                            ),
                                                                    },
                                                                },
                                                            )}
                                                            className={buttonVariants(
                                                                {
                                                                    variant:
                                                                        'ghost',
                                                                    size: 'icon',
                                                                },
                                                            )}
                                                            aria-label={`Participants of ${slot.facility} ${slot.startsAt}`}
                                                        >
                                                            <ListChecks />
                                                        </Link>
                                                    )}
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
        </>
    );
}

ActivitiesIndex.layout = {
    breadcrumbs: [{ title: 'Activities', href: index() }],
};
