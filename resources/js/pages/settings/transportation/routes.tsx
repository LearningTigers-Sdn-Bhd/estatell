import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarClock, Pencil, Plus, Route as RouteIcon } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { formatMoney } from '@/components/pms/money-text';
import { PageHeader } from '@/components/pms/page-header';
import {
    TransportationSettingsTabs,
    transportationSettingsTabs,
} from '@/components/pms/settings/transportation-settings-tabs';
import { useAvailableSwitch } from '@/components/pms/settings/use-available-switch';
import { withTabCrumb } from '@/components/pms/tab-links';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { transportation } from '@/routes/settings';
import {
    schedule,
    store,
    update,
} from '@/routes/settings/transportation/routes';

type TransportRoute = App.Data.Transportation.TransportRouteData;
type Vehicle = App.Data.Transportation.TransportVehicleData;
type Option = { value: string; label: string };
type ModeOption = Option & { perPersonLabel: string; privateLabel: string };

/** The Select value for "No charge" and "No default vehicle". */
const NONE = '';

/** The full row, so the update route can save it with a new `active`. The mode is fixed once added. */
function routeValues(route: TransportRoute) {
    const id = (value: number | null) =>
        value === null ? NONE : String(value);

    return {
        mode: route.mode as string,
        name: route.name,
        place: route.place,
        minutes: route.minutes === null ? '' : String(route.minutes),
        seats: route.seats === null ? '' : String(route.seats),
        per_person_charge_item_id: id(route.perPersonChargeItemId),
        private_charge_item_id: id(route.privateChargeItemId),
        default_vehicle_id: id(route.defaultVehicleId),
    };
}

function RouteSheet({
    open,
    onOpenChange,
    route,
    modeOptions,
    chargeItems,
    vehicles,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    route: TransportRoute | null;
    modeOptions: ModeOption[];
    chargeItems: Option[];
    vehicles: Vehicle[];
}) {
    const form = useForm(
        route === null
            ? {
                  mode: modeOptions[0]?.value ?? '',
                  name: '',
                  place: '',
                  minutes: '',
                  seats: '',
                  per_person_charge_item_id: NONE,
                  private_charge_item_id: NONE,
                  default_vehicle_id: NONE,
              }
            : routeValues(route),
    );
    const mode = modeOptions.find((option) => option.value === form.data.mode);
    const isBoat = form.data.mode === 'boat';
    const priceOptions = [{ value: NONE, label: 'No charge' }, ...chargeItems];
    const vehicleOptions = [
        { value: NONE, label: 'No default vehicle' },
        ...vehicles
            .filter((vehicle) => vehicle.mode === form.data.mode)
            .map((vehicle) => ({
                value: String(vehicle.id),
                label: vehicle.name,
            })),
    ];

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (route === null) {
            form.post(store.url(), options);
        } else {
            form.put(update.url({ transportRoute: route.id }), options);
        }
    };

    return (
        <FormOverlay
            variant="sheet"
            open={open}
            onOpenChange={onOpenChange}
            title={route === null ? 'Add route' : `Edit ${route.name}`}
            description={
                route?.directionLabel
                    ? `Used for ${route.directionLabel.toLowerCase()} only.`
                    : 'Used for trips in and out.'
            }
            errors={form.errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel={route === null ? 'Add route' : 'Save'}
            processing={form.processing}
        >
            {route === null && modeOptions.length > 1 && (
                <Field data-invalid={!!form.errors.mode}>
                    <FieldLabel htmlFor="route-mode">Mode</FieldLabel>
                    <EnumSelect
                        id="route-mode"
                        name="mode"
                        options={modeOptions}
                        value={form.data.mode}
                        onValueChange={(value) =>
                            form.setData({
                                ...form.data,
                                mode: value,
                                private_charge_item_id: NONE,
                                default_vehicle_id: NONE,
                            })
                        }
                        aria-invalid={!!form.errors.mode}
                    />
                    <FieldDescription>
                        Set once. A boat route cannot become a road route later.
                    </FieldDescription>
                    <FieldError>{form.errors.mode}</FieldError>
                </Field>
            )}
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="route-name">Name</FieldLabel>
                <Input
                    id="route-name"
                    maxLength={60}
                    placeholder={
                        isBoat
                            ? 'e.g. Terminal Feri Menumbok'
                            : 'e.g. Sandakan Airport and hotel'
                    }
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!form.errors.name}
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.place}>
                <FieldLabel htmlFor="route-place">
                    Pick-up and drop-off at
                </FieldLabel>
                <Input
                    id="route-place"
                    maxLength={120}
                    placeholder={
                        isBoat
                            ? 'e.g. Terminal Feri Menumbok'
                            : 'e.g. Sandakan Airport arrival hall'
                    }
                    value={form.data.place}
                    onChange={(event) =>
                        form.setData('place', event.target.value)
                    }
                    aria-invalid={!!form.errors.place}
                />
                <FieldError>{form.errors.place}</FieldError>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field data-invalid={!!form.errors.minutes}>
                    <FieldLabel htmlFor="route-minutes">
                        Minutes (optional)
                    </FieldLabel>
                    <Input
                        id="route-minutes"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        placeholder="e.g. 40"
                        value={form.data.minutes}
                        onChange={(event) =>
                            form.setData('minutes', event.target.value)
                        }
                        aria-invalid={!!form.errors.minutes}
                    />
                    <FieldError>{form.errors.minutes}</FieldError>
                </Field>
                <Field data-invalid={!!form.errors.seats}>
                    <FieldLabel htmlFor="route-seats">
                        Seats (optional)
                    </FieldLabel>
                    <Input
                        id="route-seats"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        placeholder="e.g. 8"
                        value={form.data.seats}
                        onChange={(event) =>
                            form.setData('seats', event.target.value)
                        }
                        aria-invalid={!!form.errors.seats}
                    />
                    <FieldError>{form.errors.seats}</FieldError>
                </Field>
            </div>
            <Field data-invalid={!!form.errors.per_person_charge_item_id}>
                <FieldLabel htmlFor="route-per-person">
                    {mode?.perPersonLabel ?? 'Per person'} price
                </FieldLabel>
                <EnumSelect
                    id="route-per-person"
                    name="per_person_charge_item_id"
                    options={priceOptions}
                    value={form.data.per_person_charge_item_id}
                    onValueChange={(value) =>
                        form.setData('per_person_charge_item_id', value)
                    }
                    aria-invalid={!!form.errors.per_person_charge_item_id}
                />
                <FieldDescription>
                    {isBoat
                        ? 'The fare of a departure that has none of its own. Use a charge item charged per guest.'
                        : 'Added when a room takes the shared van. Use a charge item charged per guest.'}
                </FieldDescription>
                <FieldError>{form.errors.per_person_charge_item_id}</FieldError>
            </Field>
            {!isBoat && (
                <Field data-invalid={!!form.errors.private_charge_item_id}>
                    <FieldLabel htmlFor="route-private">
                        {mode?.privateLabel ?? 'Private'} price
                    </FieldLabel>
                    <EnumSelect
                        id="route-private"
                        name="private_charge_item_id"
                        options={priceOptions}
                        value={form.data.private_charge_item_id}
                        onValueChange={(value) =>
                            form.setData('private_charge_item_id', value)
                        }
                        aria-invalid={!!form.errors.private_charge_item_id}
                    />
                    <FieldDescription>
                        Added once when a room books a private vehicle. A
                        package that includes the item is not charged again.
                    </FieldDescription>
                    <FieldError>
                        {form.errors.private_charge_item_id}
                    </FieldError>
                </Field>
            )}
            <Field data-invalid={!!form.errors.default_vehicle_id}>
                <FieldLabel htmlFor="route-vehicle">Default vehicle</FieldLabel>
                <EnumSelect
                    id="route-vehicle"
                    name="default_vehicle_id"
                    options={vehicleOptions}
                    value={form.data.default_vehicle_id}
                    onValueChange={(value) =>
                        form.setData('default_vehicle_id', value)
                    }
                    aria-invalid={!!form.errors.default_vehicle_id}
                />
                <FieldDescription>
                    {isBoat
                        ? 'The boat of a departure that has none of its own.'
                        : 'Suggested when staff plan the van runs.'}
                </FieldDescription>
                <FieldError>{form.errors.default_vehicle_id}</FieldError>
            </Field>
        </FormOverlay>
    );
}

export default function TransportRoutesPage({
    routes,
    modeOptions,
    chargeItems,
    vehicles,
    currency,
    modes,
}: {
    routes: TransportRoute[];
    modeOptions: ModeOption[];
    chargeItems: Option[];
    vehicles: Vehicle[];
    currency: App.Data.Property.CurrencyData | null;
    modes: App.Enums.TransportMode[];
}) {
    const [sheet, setSheet] = useState<{
        open: boolean;
        route: TransportRoute | null;
    }>({ open: false, route: null });
    const { togglingIds, toggle } =
        useAvailableSwitch<TransportRoute>('routes');
    const showMode = modeOptions.length > 1;
    const price = (amount: string | null, name: string | null) =>
        amount === null ? '—' : `${name} · ${formatMoney(amount, currency)}`;

    return (
        <>
            <Head title="Routes" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Transportation"
                    description="Where guests travel between, with the default price, seats and vehicle. A boat route's departures are on its schedule."
                />

                <TransportationSettingsTabs activeTab="routes" modes={modes}>
                    <section className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-4">
                            <h2 className="text-base font-medium">Routes</h2>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setSheet({ open: true, route: null })
                                }
                            >
                                <Plus data-icon="inline-start" />
                                Add route
                            </Button>
                        </div>

                        <div className="overflow-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-28">
                                            Available
                                        </TableHead>
                                        <TableHead>Name</TableHead>
                                        {showMode && (
                                            <TableHead>Mode</TableHead>
                                        )}
                                        <TableHead>
                                            Pick-up and drop-off
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Minutes
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Seats
                                        </TableHead>
                                        <TableHead>Per person</TableHead>
                                        <TableHead>Private</TableHead>
                                        <TableHead className="w-32">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {routes.length === 0 && (
                                        <TableRow className="hover:bg-transparent">
                                            <TableCell
                                                colSpan={showMode ? 9 : 8}
                                            >
                                                <EmptyState
                                                    icon={RouteIcon}
                                                    title="No routes yet."
                                                    description="Add a route for each place guests travel from, such as the airport or the jetty."
                                                />
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {routes.map((route) => (
                                        <TableRow
                                            key={route.id}
                                            className={
                                                route.active
                                                    ? undefined
                                                    : 'text-muted-foreground'
                                            }
                                        >
                                            <TableCell>
                                                <Switch
                                                    size="sm"
                                                    checked={route.active}
                                                    disabled={togglingIds.has(
                                                        route.id,
                                                    )}
                                                    aria-label={`Make ${route.name} ${route.active ? 'unavailable' : 'available'}`}
                                                    onCheckedChange={(active) =>
                                                        toggle(
                                                            route,
                                                            active,
                                                            update.url({
                                                                transportRoute:
                                                                    route.id,
                                                            }),
                                                            routeValues(route),
                                                        )
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                <span className="flex flex-wrap items-center gap-2">
                                                    {route.name}
                                                    {route.directionLabel && (
                                                        <Badge variant="outline">
                                                            {
                                                                route.directionLabel
                                                            }{' '}
                                                            only
                                                        </Badge>
                                                    )}
                                                </span>
                                            </TableCell>
                                            {showMode && (
                                                <TableCell>
                                                    {route.modeLabel}
                                                </TableCell>
                                            )}
                                            <TableCell>{route.place}</TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {route.minutes ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {route.seats ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {price(
                                                    route.perPersonAmount,
                                                    route.perPersonChargeItemName,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {price(
                                                    route.privateAmount,
                                                    route.privateChargeItemName,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    {route.mode === 'boat' && (
                                                        <Link
                                                            href={schedule.url({
                                                                transportRoute:
                                                                    route.id,
                                                            })}
                                                            className={buttonVariants(
                                                                {
                                                                    variant:
                                                                        'ghost',
                                                                    size: 'sm',
                                                                },
                                                            )}
                                                        >
                                                            <CalendarClock data-icon="inline-start" />
                                                            Schedule
                                                            <span className="text-muted-foreground tabular-nums">
                                                                {
                                                                    route.departureCount
                                                                }
                                                            </span>
                                                        </Link>
                                                    )}
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Edit ${route.name}`}
                                                        onClick={() =>
                                                            setSheet({
                                                                open: true,
                                                                route,
                                                            })
                                                        }
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </section>
                </TransportationSettingsTabs>
            </div>

            <RouteSheet
                key={`${sheet.route?.id ?? 'new'}-${sheet.open}`}
                open={sheet.open}
                onOpenChange={(open) =>
                    setSheet((current) => ({ ...current, open }))
                }
                route={sheet.route}
                modeOptions={modeOptions}
                chargeItems={chargeItems}
                vehicles={vehicles}
            />
        </>
    );
}

TransportRoutesPage.layout = (props: { modes: App.Enums.TransportMode[] }) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Transportation', href: transportation() }],
        transportationSettingsTabs(props.modes),
        'routes',
    ),
});
