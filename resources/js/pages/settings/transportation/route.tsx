import { Head } from '@inertiajs/react';
import { FileText, Ticket } from 'lucide-react';
import { useState } from 'react';
import { OptionalBadge } from '@/components/pms/optional-badge';
import { SettingsSection } from '@/components/pms/settings-section';
import {
    SettingsInput,
    SettingsSelect,
} from '@/components/pms/settings/form-fields';
import { TransportFareSheet } from '@/components/pms/settings/transport-fare-sheet';
import { RoutePriceField } from '@/components/pms/transportation/route-price-field';
import type { FareOption } from '@/components/pms/transportation/route-price-field';
import {
    RouteShell,
    routeHeadingClassName,
    routeLayout,
} from '@/components/pms/transportation/route-shell';
import { update } from '@/routes/settings/transportation/routes';

type TransportRoute = App.Data.Transportation.TransportRouteData;
type Option = { value: string; label: string };
type ModeOption = Option & { perPersonLabel: string; privateLabel: string };

type FareSheetProps = {
    ageGroups: App.Data.Transportation.TransportFareAgeGroupData[];
    taxes: App.Data.Catalogues.ChargeItemTaxData[];
    pricings: Option[];
    units: Option[];
    currency: App.Data.Property.CurrencyData;
};
type SheetState = {
    open: boolean;
    from: { unit: string; title: string; name: string };
    pick: (fareId: number) => void;
};

const id = (value: number | null) => (value === null ? '' : String(value));

/** The route's item for a price field when it is not a fare, for the field's warning. */
function notFare(
    itemId: number | null,
    name: string | null,
    warning: string | null,
) {
    return itemId === null || warning === null
        ? null
        : { value: String(itemId), label: name ?? '', warning };
}

/** The Prices sub-heading inside the Details card: a rule, the ticket icon of the Fares tab, a title and a line. */
function PricesHeading() {
    return (
        <div className="flex items-start gap-3 border-t pt-5 md:col-span-2">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                <Ticket aria-hidden className="size-4" />
            </span>
            <div className="min-w-0 space-y-1">
                <h4 className="text-base font-medium">Prices</h4>
                <p className="text-sm text-muted-foreground">
                    What a trip on this route costs. Pick a fare, or create one.
                </p>
            </div>
        </div>
    );
}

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
    fareSheet,
}: {
    route: TransportRoute;
    routeSwitch: App.Data.Transportation.TransportRouteSwitchData[];
    modeOption: ModeOption;
    perPersonFares: FareOption[];
    privateFares: FareOption[];
    vehicles: App.Data.Transportation.TransportVehicleData[];
    fareSheet: FareSheetProps;
}) {
    const isBoat = route.mode === 'boat';
    const perPersonLabel = `${modeOption.perPersonLabel} price`;
    const privateLabel = `${modeOption.privateLabel} price`;
    const money = new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: fareSheet.currency.code,
    });
    const [sheet, setSheet] = useState<SheetState | null>(null);

    const openSheet = (
        unit: string,
        fieldLabel: string,
        pick: (fareId: number) => void,
    ) =>
        setSheet({
            open: true,
            from: {
                unit,
                title: `${fieldLabel} for ${route.name}`,
                name: `${route.name} · ${fieldLabel.replace(/ price$/, '')}`,
            },
            pick,
        });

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
                            <PricesHeading />
                            <RoutePriceField
                                name="per_person_charge_item_id"
                                label={perPersonLabel}
                                initialValue={id(route.perPersonChargeItemId)}
                                fares={perPersonFares}
                                current={notFare(
                                    route.perPersonChargeItemId,
                                    route.perPersonChargeItemName,
                                    route.perPersonNotFare,
                                )}
                                money={money}
                                error={errors.per_person_charge_item_id}
                                description={
                                    isBoat
                                        ? 'Charged per guest. A departure with no fare of its own uses it.'
                                        : 'Charged per guest when a room takes the shared van.'
                                }
                                onNewFare={(pick) =>
                                    openSheet('per_guest', perPersonLabel, pick)
                                }
                            />
                            {!isBoat && (
                                <RoutePriceField
                                    name="private_charge_item_id"
                                    label={privateLabel}
                                    initialValue={id(route.privateChargeItemId)}
                                    fares={privateFares}
                                    current={notFare(
                                        route.privateChargeItemId,
                                        route.privateChargeItemName,
                                        route.privateNotFare,
                                    )}
                                    money={money}
                                    error={errors.private_charge_item_id}
                                    description="Charged once per trip when a room books a private vehicle."
                                    onNewFare={(pick) =>
                                        openSheet(
                                            'per_item',
                                            privateLabel,
                                            pick,
                                        )
                                    }
                                />
                            )}
                        </>
                    )}
                </SettingsSection>
            </RouteShell>

            {sheet && (
                <TransportFareSheet
                    open={sheet.open}
                    onOpenChange={(open) =>
                        setSheet((current) =>
                            current ? { ...current, open } : current,
                        )
                    }
                    fare={null}
                    ageGroups={fareSheet.ageGroups}
                    taxes={fareSheet.taxes}
                    pricings={fareSheet.pricings}
                    units={fareSheet.units}
                    currency={fareSheet.currency}
                    from={sheet.from}
                    onAdded={sheet.pick}
                />
            )}
        </>
    );
}

TransportRouteDetails.layout = (props: Parameters<typeof routeLayout>[0]) =>
    routeLayout(props, 'details');
