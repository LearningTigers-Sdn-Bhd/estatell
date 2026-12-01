import { Form, router } from '@inertiajs/react';
import { useState } from 'react';
import { BoatDepartureSheet } from '@/components/pms/settings/boat-departure-sheet';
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
import { toast } from '@/components/ui/toast';
import {
    destroy,
    update,
} from '@/routes/settings/transportation/routes/departures';

type Departure = App.Data.Boats.BoatDepartureData;
type Route = App.Data.Transportation.TransportRouteData;
type Option = { value: string; label: string };

type SheetState = {
    open: boolean;
    departure: Departure | null;
    direction: string;
    routeId: number | null;
};

/** The full row, so the update route can save it with a new `active`. */
function formValues(departure: Departure) {
    return {
        direction: departure.direction,
        leaves_at: departure.leavesAt,
        arrives_at: departure.arrivesAt,
        pickup_point: departure.pickupPoint ?? '',
        seats: departure.seats === null ? '' : String(departure.seats),
        charge_item_id:
            departure.chargeItemId === null
                ? ''
                : String(departure.chargeItemId),
        default_boat_id:
            departure.defaultBoatId === null ||
            departure.defaultBoatId === undefined
                ? ''
                : String(departure.defaultBoatId),
        active: departure.active,
    };
}

function directionWords(departure: Departure): string {
    return departure.direction === 'in' ? 'boat in' : 'boat out';
}

/**
 * The state behind a departures table: the Available switch (optimistic, and asking first when upcoming bookings use the
 * departure), the add and edit Sheet, and the delete confirm. Each departure's URLs use its own route, so a route's
 * Schedule and Boat schedules share it. The page passes the result to `BoatDepartureDialogs`.
 */
export function useBoatDepartureActions(defaultDirection: string) {
    const [sheet, setSheet] = useState<SheetState>({
        open: false,
        departure: null,
        direction: defaultDirection,
        routeId: null,
    });
    const [togglingIds, setTogglingIds] = useState<Set<number>>(new Set());
    const [deleting, setDeleting] = useState<Departure | null>(null);
    const [turningOff, setTurningOff] = useState<Departure | null>(null);

    const openAdd = (routeId: number, direction: string) =>
        setSheet({ open: true, departure: null, direction, routeId });
    const openEdit = (departure: Departure) =>
        setSheet({
            open: true,
            departure,
            direction: departure.direction,
            routeId: departure.routeId,
        });

    const toggleActive = (departure: Departure, active: boolean) => {
        const setToggling = (toggling: boolean) => {
            setTogglingIds((current) => {
                const next = new Set(current);

                if (toggling) {
                    next.add(departure.id);
                } else {
                    next.delete(departure.id);
                }

                return next;
            });
        };

        router
            .optimistic<{ departures: Departure[] }>((props) => ({
                departures: props.departures.map((item) =>
                    item.id === departure.id ? { ...item, active } : item,
                ),
            }))
            .put(
                update.url({
                    transportRoute: departure.routeId,
                    departure: departure.id,
                }),
                { ...formValues(departure), active },
                {
                    preserveScroll: true,
                    onStart: () => setToggling(true),
                    onFinish: () => setToggling(false),
                    onError: (errors) =>
                        toast.add({
                            title:
                                Object.values(errors)[0] ??
                                'The change could not be saved.',
                            type: 'error',
                        }),
                },
            );
    };

    // Turning off a departure that upcoming bookings use asks first. Everything else toggles at once.
    const requestToggle = (departure: Departure, active: boolean) => {
        if (!active && departure.upcomingBookings > 0) {
            setTurningOff(departure);

            return;
        }

        toggleActive(departure, active);
    };

    return {
        sheet,
        setSheet,
        openAdd,
        openEdit,
        togglingIds,
        requestToggle,
        deleting,
        setDeleting,
        turningOff,
        setTurningOff,
    };
}

export type BoatDepartureActions = ReturnType<typeof useBoatDepartureActions>;

/** The add and edit Sheet, the turn-off confirm and the delete confirm of a departures table. */
export function BoatDepartureDialogs({
    actions,
    routes,
    directions,
    fares,
    boats,
    crew,
    mealPeriods,
    currency,
}: {
    actions: BoatDepartureActions;
    /** The boat routes the departures belong to. The Sheet uses the departure's route for its defaults and URL. */
    routes: Route[];
    directions: Option[];
    fares: App.Data.Boats.BoatFareData[];
    boats: App.Data.Boats.BoatData[];
    crew: App.Data.Boats.BoatCrewMemberData[];
    mealPeriods: App.Data.Meals.MealPeriodData[];
    currency: App.Data.Property.CurrencyData;
}) {
    const {
        sheet,
        setSheet,
        turningOff,
        setTurningOff,
        deleting,
        setDeleting,
    } = actions;
    const sheetRoute =
        routes.find((route) => route.id === sheet.routeId) ?? routes[0];

    return (
        <>
            {sheetRoute && (
                <BoatDepartureSheet
                    route={sheetRoute}
                    open={sheet.open}
                    onOpenChange={(open) =>
                        setSheet((current) => ({ ...current, open }))
                    }
                    departure={sheet.departure}
                    defaultDirection={sheet.direction}
                    directions={directions}
                    fares={fares}
                    boats={boats}
                    crew={crew}
                    mealPeriods={mealPeriods}
                    currency={currency}
                />
            )}

            <AlertDialog
                open={turningOff !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setTurningOff(null);
                    }
                }}
            >
                <AlertDialogContent>
                    {turningOff && (
                        <Form
                            {...update.form({
                                transportRoute: turningOff.routeId,
                                departure: turningOff.id,
                            })}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setTurningOff(null)}
                        >
                            {({ processing }) => (
                                <>
                                    {Object.entries({
                                        ...formValues(turningOff),
                                        active: false,
                                    }).map(([name, value]) => (
                                        <input
                                            key={name}
                                            type="hidden"
                                            name={name}
                                            value={String(value)}
                                        />
                                    ))}
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>
                                            Turn off {turningOff.leavesAt}{' '}
                                            {directionWords(turningOff)}?
                                        </AlertDialogTitle>
                                        <AlertDialogDescription>
                                            {turningOff.upcomingBookings === 1
                                                ? '1 upcoming booking uses'
                                                : `${turningOff.upcomingBookings} upcoming bookings use`}{' '}
                                            the {turningOff.leavesAt}{' '}
                                            {directionWords(turningOff)}. They
                                            keep it. New bookings cannot choose
                                            it.
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel>
                                            Cancel
                                        </AlertDialogCancel>
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                            focusableWhenDisabled
                                        >
                                            {processing && (
                                                <Spinner data-icon="inline-start" />
                                            )}
                                            Turn off
                                        </Button>
                                    </AlertDialogFooter>
                                </>
                            )}
                        </Form>
                    )}
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleting(null);
                    }
                }}
            >
                <AlertDialogContent>
                    {deleting && (
                        <Form
                            {...destroy.form({
                                transportRoute: deleting.routeId,
                                departure: deleting.id,
                            })}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDeleting(null)}
                        >
                            {({ processing }) => (
                                <>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>
                                            Delete {deleting.leavesAt}{' '}
                                            {directionWords(deleting)}?
                                        </AlertDialogTitle>
                                        <AlertDialogDescription>
                                            The departure is removed from the
                                            list.
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel>
                                            Cancel
                                        </AlertDialogCancel>
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                            focusableWhenDisabled
                                        >
                                            {processing && (
                                                <Spinner data-icon="inline-start" />
                                            )}
                                            Delete departure
                                        </Button>
                                    </AlertDialogFooter>
                                </>
                            )}
                        </Form>
                    )}
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
