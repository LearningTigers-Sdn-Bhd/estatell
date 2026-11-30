import { Head } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { OptionalBadge } from '@/components/pms/optional-badge';
import { SettingsSection } from '@/components/pms/settings-section';
import {
    SettingsInput,
    SettingsSelect,
} from '@/components/pms/settings/form-fields';
import {
    RouteShell,
    routeHeadingClassName,
    routeLayout,
} from '@/components/pms/transportation/route-shell';
import { update } from '@/routes/settings/transportation/routes';

type TransportRoute = App.Data.Transportation.TransportRouteData;
type Option = { value: string; label: string };
type ModeOption = Option & { perPersonLabel: string; privateLabel: string };

const id = (value: number | null) => (value === null ? '' : String(value));

/**
 * A route's Details tab: where it runs and its default price, seats and vehicle. The Available switch stays on the
 * Routes list, so this form sends no `active` and keeps the route's state.
 */
export default function TransportRouteDetails({
    route,
    modeOption,
    perPersonFares,
    privateFares,
    vehicles,
}: {
    route: TransportRoute;
    routeSwitch: App.Data.Transportation.TransportRouteSwitchData[];
    modeOption: ModeOption;
    perPersonFares: Option[];
    privateFares: Option[];
    vehicles: App.Data.Transportation.TransportVehicleData[];
}) {
    const isBoat = route.mode === 'boat';

    return (
        <>
            <Head title={route.name} />
            <RouteShell route={route} activeTab="details">
                <SettingsSection
                    key={route.id}
                    form={update.form({ transportRoute: route.id })}
                    title="Details"
                    icon={FileText}
                    headerClassName={routeHeadingClassName}
                    description={
                        isBoat
                            ? 'Where the boats run, and what a departure uses when it has no value of its own.'
                            : 'Where the vans run, and what a transfer on this route is charged.'
                    }
                    submitLabel="Save details"
                    guardUnsavedChanges
                    saveBar
                >
                    {(errors) => (
                        <>
                            <SettingsInput
                                name="name"
                                label="Name"
                                value={route.name}
                                error={errors.name}
                                placeholder={
                                    isBoat
                                        ? 'e.g. Terminal Feri Menumbok'
                                        : 'e.g. Sandakan Airport and hotel'
                                }
                            />
                            <SettingsInput
                                name="place"
                                label="Pick-up and drop-off at"
                                value={route.place}
                                error={errors.place}
                                placeholder={
                                    isBoat
                                        ? 'e.g. Terminal Feri Menumbok'
                                        : 'e.g. Sandakan Airport arrival hall'
                                }
                            />
                            <SettingsInput
                                name="minutes"
                                label={
                                    <>
                                        Minutes <OptionalBadge />
                                    </>
                                }
                                type="number"
                                min={1}
                                value={route.minutes}
                                error={errors.minutes}
                                placeholder="e.g. 40"
                            />
                            <SettingsInput
                                name="seats"
                                label={
                                    <>
                                        Seats <OptionalBadge />
                                    </>
                                }
                                type="number"
                                min={1}
                                value={route.seats}
                                error={errors.seats}
                                placeholder="e.g. 8"
                                description={
                                    isBoat
                                        ? 'For a departure with no seats of its own. Empty: no limit.'
                                        : undefined
                                }
                            />
                            <SettingsSelect
                                name="per_person_charge_item_id"
                                label={`${modeOption.perPersonLabel} price`}
                                value={id(route.perPersonChargeItemId)}
                                options={perPersonFares}
                                allLabel="No charge"
                                error={errors.per_person_charge_item_id}
                                description={
                                    isBoat
                                        ? 'The fare of a departure with no fare of its own. Lists fares charged per guest.'
                                        : 'Added when a room takes the shared van. Lists fares charged per guest.'
                                }
                            />
                            {!isBoat && (
                                <SettingsSelect
                                    name="private_charge_item_id"
                                    label={`${modeOption.privateLabel} price`}
                                    value={id(route.privateChargeItemId)}
                                    options={privateFares}
                                    allLabel="No charge"
                                    error={errors.private_charge_item_id}
                                    description="Added once when a room books a private vehicle. Lists fares charged once per trip."
                                />
                            )}
                            <SettingsSelect
                                name="default_vehicle_id"
                                label="Default vehicle"
                                value={id(route.defaultVehicleId)}
                                options={vehicles.map((vehicle) => ({
                                    value: String(vehicle.id),
                                    label: vehicle.name,
                                }))}
                                allLabel="None"
                                error={errors.default_vehicle_id}
                                description={
                                    isBoat
                                        ? 'The boat of a departure with no boat of its own.'
                                        : 'Suggested when staff plan the van runs.'
                                }
                            />
                        </>
                    )}
                </SettingsSection>
            </RouteShell>
        </>
    );
}

TransportRouteDetails.layout = (props: Parameters<typeof routeLayout>[0]) =>
    routeLayout(props, 'details');
