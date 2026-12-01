import { Head } from '@inertiajs/react';
import { ArrowDownToLine, ArrowUpFromLine, Layers } from 'lucide-react';
import { useState } from 'react';
import { FilterBar } from '@/components/pms/filter-bar';
import { PageHeader } from '@/components/pms/page-header';
import {
    BoatDepartureDialogs,
    useBoatDepartureActions,
} from '@/components/pms/settings/boat-departure-actions';
import { BoatDepartureTable } from '@/components/pms/settings/boat-departure-table';
import {
    TransportationSettingsTabs,
    transportationSettingsTabs,
} from '@/components/pms/settings/transportation-settings-tabs';
import { withTabCrumb } from '@/components/pms/tab-links';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { transportation } from '@/routes/settings';

type Departure = App.Data.Boats.BoatDepartureData;
type Option = { value: string; label: string };

/**
 * Settings › Transportation › Boat schedules: every boat route's departures, one table per direction in leave-time
 * order. Staff switch, edit and delete them here; a departure is added on its route's Schedule.
 */
export default function BoatSchedulesPage({
    routes,
    departures,
    mealPeriods,
    fares,
    boats,
    crew,
    directions,
    currency,
}: {
    routes: App.Data.Transportation.TransportRouteData[];
    departures: Departure[];
    mealPeriods: App.Data.Meals.MealPeriodData[];
    fares: App.Data.Boats.BoatFareData[];
    boats: App.Data.Boats.BoatData[];
    crew: App.Data.Boats.BoatCrewMemberData[];
    directions: Option[];
    currency: App.Data.Property.CurrencyData;
}) {
    const actions = useBoatDepartureActions(directions[0]?.value ?? 'in');
    const [search, setSearch] = useState('');
    /** `all`, or one direction's value: the other direction's section is hidden. */
    const [directionFilter, setDirectionFilter] = useState('all');
    const money = new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: currency.code,
    });
    const term = search.trim().toLowerCase();
    const matches = (departure: Departure) =>
        term === '' ||
        [departure.routeName ?? '', departure.leavesAt, departure.arrivesAt]
            .join(' ')
            .toLowerCase()
            .includes(term);

    return (
        <>
            <Head title="Boat schedules" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Transportation"
                    description="Where guests travel between, with the default price, seats and vehicle. Open a boat route to set its departures."
                />

                <TransportationSettingsTabs activeTab="boat-schedules">
                    <div className="flex flex-col gap-6">
                        <div className="flex flex-col gap-3">
                            <div className="flex flex-col gap-1">
                                <h2 className="text-base font-medium">
                                    Boat schedules
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Every boat route's times. Open a route to
                                    add a departure.
                                </p>
                            </div>
                            <FilterBar
                                search={search}
                                onSearchChange={setSearch}
                                searchPlaceholder="Search routes or times"
                            >
                                <ToggleGroup
                                    variant="outline"
                                    spacing={0}
                                    value={[directionFilter]}
                                    onValueChange={(value) =>
                                        value[0] && setDirectionFilter(value[0])
                                    }
                                    aria-label="Direction"
                                >
                                    <ToggleGroupItem value="all">
                                        <Layers data-icon="inline-start" />
                                        All
                                    </ToggleGroupItem>
                                    {directions.map((direction) => {
                                        const Icon =
                                            direction.value === 'in'
                                                ? ArrowDownToLine
                                                : ArrowUpFromLine;

                                        return (
                                            <ToggleGroupItem
                                                key={direction.value}
                                                value={direction.value}
                                            >
                                                <Icon data-icon="inline-start" />
                                                {direction.label}
                                            </ToggleGroupItem>
                                        );
                                    })}
                                </ToggleGroup>
                            </FilterBar>
                        </div>

                        <div className="flex flex-col gap-8">
                            {directions
                                .filter(
                                    (direction) =>
                                        directionFilter === 'all' ||
                                        direction.value === directionFilter,
                                )
                                .map((direction) => {
                                    const rows = departures.filter(
                                        (departure) =>
                                            departure.direction ===
                                                direction.value &&
                                            matches(departure),
                                    );

                                    return (
                                        <section
                                            key={direction.value}
                                            className="flex flex-col gap-2"
                                        >
                                            <h3 className="text-sm font-medium">
                                                {direction.label}
                                            </h3>

                                            <BoatDepartureTable
                                                departures={rows}
                                                directionLabel={direction.label}
                                                emptyTitle={
                                                    term === ''
                                                        ? undefined
                                                        : `No ${direction.label.toLowerCase()} departures match your search.`
                                                }
                                                emptyDescription={
                                                    term === ''
                                                        ? 'Open a boat route on the Routes tab to add a departure.'
                                                        : 'Try a route name or a time.'
                                                }
                                                routes={routes}
                                                showRoute
                                                mealPeriods={mealPeriods}
                                                money={money}
                                                togglingIds={
                                                    actions.togglingIds
                                                }
                                                onToggleActive={
                                                    actions.requestToggle
                                                }
                                                onEdit={actions.openEdit}
                                                onDelete={actions.setDeleting}
                                            />
                                        </section>
                                    );
                                })}
                        </div>
                    </div>
                </TransportationSettingsTabs>
            </div>

            <BoatDepartureDialogs
                actions={actions}
                routes={routes}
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

BoatSchedulesPage.layout = () => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Transportation', href: transportation() }],
        transportationSettingsTabs(),
        'boat-schedules',
    ),
});
