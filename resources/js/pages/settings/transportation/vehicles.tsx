import { Head, useForm } from '@inertiajs/react';
import { Bus, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { PageHeader } from '@/components/pms/page-header';
import {
    TransportationSettingsTabs,
    transportationSettingsTabs,
} from '@/components/pms/settings/transportation-settings-tabs';
import { useAvailableSwitch } from '@/components/pms/settings/use-available-switch';
import { withTabCrumb } from '@/components/pms/tab-links';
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
import { transportation } from '@/routes/settings';
import { store, update } from '@/routes/settings/transportation/vehicles';

type Vehicle = App.Data.Transportation.TransportVehicleData;
type Mode = App.Enums.TransportMode;

/** The full row, so the update route can save it with a new `active`. The mode is fixed once added. */
function vehicleValues(vehicle: Vehicle) {
    return {
        mode: vehicle.mode as string,
        name: vehicle.name,
        registration: vehicle.registration ?? '',
        seats: vehicle.seats === null ? '' : String(vehicle.seats),
    };
}

function VehicleDialog({
    open,
    onOpenChange,
    vehicle,
    modeOptions,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    vehicle: Vehicle | null;
    modeOptions: EnumOption[];
}) {
    const form = useForm(
        vehicle === null
            ? {
                  mode: modeOptions[0]?.value ?? '',
                  name: '',
                  registration: '',
                  seats: '',
              }
            : vehicleValues(vehicle),
    );
    const isBoat = form.data.mode === 'boat';

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (vehicle === null) {
            form.post(store.url(), options);
        } else {
            form.put(update.url({ vehicle: vehicle.id }), options);
        }
    };

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open={open}
            onOpenChange={onOpenChange}
            title={vehicle === null ? 'Add vehicle' : `Edit ${vehicle.name}`}
            errors={form.errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel={vehicle === null ? 'Add vehicle' : 'Save'}
            processing={form.processing}
        >
            {vehicle === null && modeOptions.length > 1 && (
                <Field data-invalid={!!form.errors.mode}>
                    <FieldLabel htmlFor="vehicle-mode">Mode</FieldLabel>
                    <EnumSelect
                        id="vehicle-mode"
                        name="mode"
                        options={modeOptions}
                        value={form.data.mode}
                        onValueChange={(value) => form.setData('mode', value)}
                        aria-invalid={!!form.errors.mode}
                    />
                    <FieldDescription>
                        Set once. A boat cannot become a road vehicle later.
                    </FieldDescription>
                    <FieldError>{form.errors.mode}</FieldError>
                </Field>
            )}
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="vehicle-name">Name</FieldLabel>
                <Input
                    id="vehicle-name"
                    maxLength={60}
                    placeholder={isBoat ? 'e.g. MV Sand Bay 1' : 'e.g. Van 1'}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!form.errors.name}
                    autoFocus
                />
                <FieldDescription>
                    {isBoat
                        ? 'Printed on the boat manifest.'
                        : 'Printed on the transfer run sheet.'}
                </FieldDescription>
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.registration}>
                <FieldLabel htmlFor="vehicle-registration">
                    Registration (optional)
                </FieldLabel>
                <Input
                    id="vehicle-registration"
                    maxLength={30}
                    placeholder={isBoat ? 'e.g. SA10716' : 'e.g. SA 1234 B'}
                    value={form.data.registration}
                    onChange={(event) =>
                        form.setData('registration', event.target.value)
                    }
                    aria-invalid={!!form.errors.registration}
                />
                <FieldError>{form.errors.registration}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.seats}>
                <FieldLabel htmlFor="vehicle-seats">
                    Seats (optional)
                </FieldLabel>
                <Input
                    id="vehicle-seats"
                    type="number"
                    inputMode="numeric"
                    min={1}
                    placeholder={isBoat ? 'e.g. 20' : 'e.g. 10'}
                    value={form.data.seats}
                    onChange={(event) =>
                        form.setData('seats', event.target.value)
                    }
                    aria-invalid={!!form.errors.seats}
                />
                <FieldDescription>
                    Guest seats, not the {isBoat ? 'crew' : 'driver'}. Leave
                    empty for no limit.
                </FieldDescription>
                <FieldError>{form.errors.seats}</FieldError>
            </Field>
        </FormOverlay>
    );
}

export default function TransportVehiclesPage({
    modes,
    modeOptions,
    vehicles,
}: {
    modes: Mode[];
    modeOptions: EnumOption[];
    vehicles: Vehicle[];
}) {
    const [dialog, setDialog] = useState<{
        open: boolean;
        vehicle: Vehicle | null;
    }>({ open: false, vehicle: null });
    const { togglingIds, toggle } = useAvailableSwitch<Vehicle>('vehicles');
    const showMode = modes.length > 1;

    return (
        <>
            <Head title="Vehicles" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Transportation"
                    description="Your own boats and road vehicles, picked for each run on the boards."
                />

                <TransportationSettingsTabs activeTab="vehicles" modes={modes}>
                    <section className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-4">
                            <h2 className="text-base font-medium">Vehicles</h2>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    setDialog({ open: true, vehicle: null })
                                }
                            >
                                <Plus data-icon="inline-start" />
                                Add vehicle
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
                                        <TableHead>Registration</TableHead>
                                        <TableHead className="text-right">
                                            Seats
                                        </TableHead>
                                        <TableHead className="w-12">
                                            <span className="sr-only">
                                                Edit
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {vehicles.length === 0 && (
                                        <TableRow className="hover:bg-transparent">
                                            <TableCell
                                                colSpan={showMode ? 6 : 5}
                                            >
                                                <EmptyState
                                                    icon={Bus}
                                                    title="No vehicles yet."
                                                    description="Add the boats and vans you run, so the boards can name the vehicle of each run."
                                                />
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {vehicles.map((vehicle) => (
                                        <TableRow
                                            key={vehicle.id}
                                            className={
                                                vehicle.active
                                                    ? undefined
                                                    : 'text-muted-foreground'
                                            }
                                        >
                                            <TableCell>
                                                <Switch
                                                    size="sm"
                                                    checked={vehicle.active}
                                                    disabled={togglingIds.has(
                                                        vehicle.id,
                                                    )}
                                                    aria-label={`Make ${vehicle.name} ${vehicle.active ? 'unavailable' : 'available'}`}
                                                    onCheckedChange={(active) =>
                                                        toggle(
                                                            vehicle,
                                                            active,
                                                            update.url({
                                                                vehicle:
                                                                    vehicle.id,
                                                            }),
                                                            vehicleValues(
                                                                vehicle,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {vehicle.name}
                                            </TableCell>
                                            {showMode && (
                                                <TableCell>
                                                    {vehicle.modeLabel}
                                                </TableCell>
                                            )}
                                            <TableCell>
                                                {vehicle.registration ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {vehicle.seats ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Edit ${vehicle.name}`}
                                                    onClick={() =>
                                                        setDialog({
                                                            open: true,
                                                            vehicle,
                                                        })
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </section>
                </TransportationSettingsTabs>
            </div>

            <VehicleDialog
                key={`${dialog.vehicle?.id ?? 'new'}-${dialog.open}`}
                open={dialog.open}
                onOpenChange={(open) =>
                    setDialog((current) => ({ ...current, open }))
                }
                vehicle={dialog.vehicle}
                modeOptions={modeOptions}
            />
        </>
    );
}

TransportVehiclesPage.layout = (props: { modes: Mode[] }) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Transportation', href: transportation() }],
        transportationSettingsTabs(props.modes),
        'vehicles',
    ),
});
