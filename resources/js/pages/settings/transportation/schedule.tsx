import { Head } from '@inertiajs/react';
import { ArrowDownToLine, ArrowUpFromLine, Plus } from 'lucide-react';
import {
    BoatDepartureDialogs,
    useBoatDepartureActions,
} from '@/components/pms/settings/boat-departure-actions';
import { BoatDepartureTable } from '@/components/pms/settings/boat-departure-table';
import { PanelHeading } from '@/components/pms/panel-heading';
import {
    RouteShell,
    routeLayout,
} from '@/components/pms/transportation/route-shell';
import { Button } from '@/components/ui/button';

type Departure = App.Data.Boats.BoatDepartureData;
type Option = { value: string; label: string };

export default function RouteSchedulePage({
    route,
    departures,
    mealPeriods,
    fares,
    boats,
    crew,
    directions,
    currency,
}: {
    route: App.Data.Transportation.TransportRouteData;
    routeSwitch: App.Data.Transportation.TransportRouteSwitchData[];
    departures: Departure[];
    mealPeriods: App.Data.Meals.MealPeriodData[];
    fares: App.Data.Boats.BoatFareData[];
    boats: App.Data.Boats.BoatData[];
    crew: App.Data.Boats.BoatCrewMemberData[];
    directions: Option[];
    currency: App.Data.Property.CurrencyData;
}) {
    const actions = useBoatDepartureActions(directions[0]?.value ?? 'in');
    const money = new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: currency.code,
    });

    return (
        <>
            <Head title={`${route.name} schedule`} />

            <RouteShell route={route} activeTab="schedule">
                <div className="flex flex-col gap-8">
                    {directions.map((direction) => {
                        const rows = departures.filter(
                            (departure) =>
                                departure.direction === direction.value,
                        );

                        return (
                            <section
                                key={direction.value}
                                className="flex flex-col gap-3"
                            >
                                <PanelHeading
                                    icon={
                                        direction.value === 'in'
                                            ? ArrowDownToLine
                                            : ArrowUpFromLine
                                    }
                                    title={direction.label}
                                    description="Guests pick one of these times on their booking."
                                    actions={
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                actions.openAdd(
                                                    route.id,
                                                    direction.value,
                                                )
                                            }
                                        >
                                            <Plus data-icon="inline-start" />
                                            Add departure
                                        </Button>
                                    }
                                />

                                <BoatDepartureTable
                                    departures={rows}
                                    directionLabel={direction.label}
                                    emptyDescription="Add a departure so guests can pick a time on their booking."
                                    routes={[route]}
                                    mealPeriods={mealPeriods}
                                    money={money}
                                    togglingIds={actions.togglingIds}
                                    onToggleActive={actions.requestToggle}
                                    onEdit={actions.openEdit}
                                    onDelete={actions.setDeleting}
                                />
                            </section>
                        );
                    })}
                </div>
            </RouteShell>

            <BoatDepartureDialogs
                actions={actions}
                routes={[route]}
                directions={directions}
                fares={fares}
                boats={boats}
                crew={crew}
                mealPeriods={mealPeriods}
                currency={currency}
            />
        </>
    );
}

RouteSchedulePage.layout = (props: Parameters<typeof routeLayout>[0]) =>
    routeLayout(props, 'schedule');
