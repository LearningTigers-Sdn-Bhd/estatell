import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Armchair,
    Layers,
    Plus,
    Route as RouteIcon,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { FilterBar } from '@/components/pms/filter-bar';
import { MoneyText } from '@/components/pms/money-text';
import { PageHeader } from '@/components/pms/page-header';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { DeleteConfirmDialog } from '@/components/pms/settings/delete-confirm-dialog';
import { RowActionsMenu } from '@/components/pms/settings/row-actions-menu';
import {
    TransportationSettingsTabs,
    transportationSettingsTabs,
} from '@/components/pms/settings/transportation-settings-tabs';
import { useAvailableSwitch } from '@/components/pms/settings/use-available-switch';
import { StatusBadge } from '@/components/pms/status-badge';
import { withTabCrumb } from '@/components/pms/tab-links';
import { transportModeIcon } from '@/components/pms/transportation/route-shell';
import { Button } from '@/components/ui/button';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { transportation } from '@/routes/settings';
import {
    destroy,
    show,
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

/** Add a route. Saving opens the new route's page, where it is edited from then on. */
function AddRouteSheet({
    open,
    onOpenChange,
    modeOptions,
    perPersonFares,
    privateFares,
    vehicles,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    modeOptions: ModeOption[];
    perPersonFares: Option[];
    privateFares: Option[];
    vehicles: Vehicle[];
}) {
    const form = useForm({
        mode: modeOptions[0]?.value ?? '',
        name: '',
        place: '',
        minutes: '',
        seats: '',
        per_person_charge_item_id: NONE,
        private_charge_item_id: NONE,
        default_vehicle_id: NONE,
    });
    const mode = modeOptions.find((option) => option.value === form.data.mode);
    const isBoat = form.data.mode === 'boat';
    const noCharge = { value: NONE, label: 'No charge' };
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
        form.post(store.url(), { onSuccess: () => onOpenChange(false) });
    };

    return (
        <FormOverlay
            variant="sheet"
            open={open}
            onOpenChange={onOpenChange}
            title="Add route"
            description="Used for trips in and out."
            errors={form.errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel="Add route"
            processing={form.processing}
        >
            {modeOptions.length > 1 && (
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
                <SearchableSelect
                    id="route-per-person"
                    name="per_person_charge_item_id"
                    options={[noCharge, ...perPersonFares]}
                    value={form.data.per_person_charge_item_id}
                    onValueChange={(value) =>
                        form.setData('per_person_charge_item_id', value)
                    }
                    invalid={!!form.errors.per_person_charge_item_id}
                />
                <FieldDescription>
                    {isBoat
                        ? 'The fare of a departure that has none of its own. No price yet? Add the route, then create one on its page.'
                        : 'Added when a room takes the shared van. No price yet? Add the route, then create one on its page.'}
                </FieldDescription>
                <FieldError>{form.errors.per_person_charge_item_id}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.private_charge_item_id}>
                <FieldLabel htmlFor="route-private">
                    {mode?.privateLabel ?? 'Private'} price
                </FieldLabel>
                <SearchableSelect
                    id="route-private"
                    name="private_charge_item_id"
                    options={[noCharge, ...privateFares]}
                    value={form.data.private_charge_item_id}
                    onValueChange={(value) =>
                        form.setData('private_charge_item_id', value)
                    }
                    invalid={!!form.errors.private_charge_item_id}
                />
                <FieldDescription>
                    {isBoat
                        ? 'Added once when a room books a charter.'
                        : 'Added once when a room books a private vehicle.'}{' '}
                    No price yet? Add the route, then create one on its page.
                </FieldDescription>
                <FieldError>{form.errors.private_charge_item_id}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.default_vehicle_id}>
                <FieldLabel htmlFor="route-vehicle">Default vehicle</FieldLabel>
                <SearchableSelect
                    id="route-vehicle"
                    name="default_vehicle_id"
                    options={vehicleOptions}
                    value={form.data.default_vehicle_id}
                    onValueChange={(value) =>
                        form.setData('default_vehicle_id', value)
                    }
                    invalid={!!form.errors.default_vehicle_id}
                    clearable={false}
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
    perPersonFares,
    privateFares,
    vehicles,
    currency,
}: {
    routes: TransportRoute[];
    modeOptions: ModeOption[];
    perPersonFares: Option[];
    privateFares: Option[];
    vehicles: Vehicle[];
    currency: App.Data.Property.CurrencyData | null;
}) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<TransportRoute | null>(null);
    const { togglingIds, toggle } =
        useAvailableSwitch<TransportRoute>('routes');
    const [search, setSearch] = useState('');
    const [modeFilter, setModeFilter] = useState<
        'all' | App.Enums.TransportMode
    >('all');
    const showMode = modeOptions.length > 1;
    const term = search.trim().toLowerCase();
    const shown = routes.filter(
        (route) =>
            (modeFilter === 'all' || route.mode === modeFilter) &&
            (term === '' ||
                route.name.toLowerCase().includes(term) ||
                route.place.toLowerCase().includes(term)),
    );
    const currencyCode = currency?.code ? ` (${currency.code})` : '';
    /** The fare's name on the first line and its plain amount below it; the currency is in the header. */
    /** A price cell: the item's name and amount. A ⚠ marks an item that is not a fare, with the reason on hover. */
    const price = (
        amount: string | null,
        name: string | null,
        notFare: string | null,
    ) =>
        name === null ? (
            <span className="text-muted-foreground">—</span>
        ) : (
            <span className="flex flex-col">
                {notFare ? (
                    <Tooltip>
                        <TooltipTrigger
                            render={
                                <span className="inline-flex items-center gap-1 text-warning-text" />
                            }
                        >
                            <TriangleAlert
                                aria-label="Not a fare"
                                className="size-3.5 shrink-0"
                            />
                            {name}
                        </TooltipTrigger>
                        <TooltipContent>{notFare}</TooltipContent>
                    </Tooltip>
                ) : (
                    <span>{name}</span>
                )}
                {amount !== null && (
                    <span className="text-muted-foreground">
                        <MoneyText amount={amount} currency={currency} plain />
                    </span>
                )}
            </span>
        );

    return (
        <>
            <Head title="Routes" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Transportation"
                    description="Where guests travel between, with the default price, seats and vehicle. Open a boat route to set its departures."
                />

                <TransportationSettingsTabs activeTab="routes">
                    <section className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-4">
                            <h2 className="text-base font-medium">Routes</h2>
                            <Button
                                variant="outline"
                                onClick={() => setAdding(true)}
                            >
                                <Plus data-icon="inline-start" />
                                Add route
                            </Button>
                        </div>

                        <FilterBar
                            search={search}
                            onSearchChange={setSearch}
                            searchPlaceholder="Search routes"
                        >
                            {showMode && (
                                <ToggleGroup
                                    variant="outline"
                                    spacing={0}
                                    value={[modeFilter]}
                                    onValueChange={(value) =>
                                        value[0] &&
                                        setModeFilter(
                                            value[0] as typeof modeFilter,
                                        )
                                    }
                                    aria-label="Mode"
                                >
                                    <ToggleGroupItem value="all">
                                        <Layers data-icon="inline-start" />
                                        All
                                    </ToggleGroupItem>
                                    {modeOptions.map((option) => {
                                        const Icon = transportModeIcon(
                                            option.value as App.Enums.TransportMode,
                                        );

                                        return (
                                            <ToggleGroupItem
                                                key={option.value}
                                                value={option.value}
                                            >
                                                <Icon data-icon="inline-start" />
                                                {option.label}
                                            </ToggleGroupItem>
                                        );
                                    })}
                                </ToggleGroup>
                            )}
                        </FilterBar>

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
                                        <TableHead>
                                            Per person{currencyCode}
                                        </TableHead>
                                        <TableHead>
                                            Private{currencyCode}
                                        </TableHead>
                                        <TableHead className="w-20">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {shown.length === 0 && (
                                        <TableRow className="hover:bg-transparent">
                                            <TableCell
                                                colSpan={showMode ? 9 : 8}
                                            >
                                                {routes.length === 0 ? (
                                                    <EmptyState
                                                        icon={RouteIcon}
                                                        title="No routes yet."
                                                        description="Add a route for each place guests travel from, such as the airport or the jetty."
                                                    />
                                                ) : (
                                                    <EmptyState
                                                        icon={RouteIcon}
                                                        title="No routes match."
                                                        description="Try another name or place, or show all modes."
                                                    />
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {shown.map((route) => (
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
                                                    <Link
                                                        href={show.url({
                                                            transportRoute:
                                                                route.id,
                                                        })}
                                                        className="hover:underline"
                                                    >
                                                        {route.name}
                                                    </Link>
                                                </span>
                                            </TableCell>
                                            {showMode && (
                                                <TableCell>
                                                    <StatusBadge
                                                        status={route.modeBadge}
                                                        icon={transportModeIcon(
                                                            route.mode,
                                                        )}
                                                    />
                                                </TableCell>
                                            )}
                                            <TableCell>{route.place}</TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {route.minutes ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {route.seats === null ? (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1">
                                                        {route.seats}
                                                        <Armchair
                                                            aria-hidden
                                                            className="size-3.5 text-muted-foreground"
                                                        />
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {price(
                                                    route.perPersonAmount,
                                                    route.perPersonChargeItemName,
                                                    route.perPersonNotFare,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {price(
                                                    route.privateAmount,
                                                    route.privateChargeItemName,
                                                    route.privateNotFare,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <RowActionsMenu
                                                    name={route.name}
                                                    onEdit={() =>
                                                        router.visit(
                                                            show.url({
                                                                transportRoute:
                                                                    route.id,
                                                            }),
                                                        )
                                                    }
                                                    onDelete={() =>
                                                        setDeleting(route)
                                                    }
                                                    deleteBlockedReason={deleteBlockedReason(
                                                        route,
                                                    )}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </section>
                </TransportationSettingsTabs>
            </div>

            <DeleteConfirmDialog
                form={
                    deleting
                        ? destroy.form({ transportRoute: deleting.id })
                        : null
                }
                onClose={() => setDeleting(null)}
                title={`Delete ${deleting?.name ?? ''}?`}
                description="It leaves this list, the pickers and Boat schedules. Past trips, sailings and reports keep the name."
                submitLabel="Delete route"
            />

            <AddRouteSheet
                key={String(adding)}
                open={adding}
                onOpenChange={setAdding}
                modeOptions={modeOptions}
                perPersonFares={perPersonFares}
                privateFares={privateFares}
                vehicles={vehicles}
            />
        </>
    );
}

/** Why Delete is off for a route: a departure that is on, or an open booking with a trip on it. */
function deleteBlockedReason(route: TransportRoute): string | null {
    if (route.activeDepartures > 0) {
        const n = route.activeDepartures;

        return `${n} ${n === 1 ? 'departure is' : 'departures are'} on. Turn them off on the route's Schedule first, or turn the route off.`;
    }

    if (route.openBookings > 0) {
        const n = route.openBookings;

        return `${n} open ${n === 1 ? 'booking has a trip' : 'bookings have trips'} on this route. Move or remove those trips first, or turn the route off.`;
    }

    return null;
}

TransportRoutesPage.layout = () => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Transportation', href: transportation() }],
        transportationSettingsTabs(),
        'routes',
    ),
});
