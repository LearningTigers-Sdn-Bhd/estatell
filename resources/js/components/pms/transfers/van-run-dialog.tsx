import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { PhoneInput } from '@/components/pms/phone-input';
import { PickRow, TransportPicker } from '@/components/pms/transport-picker';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { pickFields, pickOf, pickStatus } from '@/lib/transport-picks';
import type { TransportPick, TransportPickOption } from '@/lib/transport-picks';
import { run } from '@/routes/transfers';

/**
 * Put on a van: the picked transfers get one vehicle and driver and, when a time is given, one pick-up time, so they
 * show as one run on the Vans board. A run's ⋯ menu opens it as Change van run, filled with the run's van, driver and
 * time. A van or driver can be typed by name: the server adds it when the run saves.
 * See docs/24-transportation/09-transfers-page.md#put-on-a-van.
 */
export function VanRunDialog({
    open,
    onOpenChange,
    transferIds,
    pax,
    seatsOf,
    vehicleOptions,
    driverOptions,
    jobWarning,
    onDone,
    title = 'Put on a van',
    submitLabel = 'Put on van',
    initial,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    transferIds: number[];
    pax: number;
    seatsOf: (vehicleId: number) => number | null;
    /** Every van and driver, turned-off ones included so a typed name can turn them back on. */
    vehicleOptions: TransportPickOption[];
    driverOptions: TransportPickOption[];
    /** "Van 1 is on a job at 08:00 (Diesel).", when the van has a job during the run; a warning only. */
    jobWarning?: (
        vehicleId: number,
        pickupTime: string | null,
    ) => string | null;
    onDone: () => void;
    title?: string;
    submitLabel?: string;
    /** The run's van, driver and time, when changing a run. */
    initial?: {
        vehicleId: number | null;
        driverId: number | null;
        pickupTime: string;
    };
}) {
    const form = useForm<{
        transfer_ids: number[];
        vehicle: TransportPick | null;
        driver: TransportPick | null;
        vehicle_registration: string;
        driver_phone: string;
        pickup_time: string;
    }>({
        transfer_ids: transferIds,
        vehicle: pickOf(initial?.vehicleId ?? null, vehicleOptions),
        driver: pickOf(initial?.driverId ?? null, driverOptions),
        vehicle_registration: '',
        driver_phone: '',
        pickup_time: initial?.pickupTime ?? '',
    });
    // The server names the fields it sends (`boat_id`, `boat_name`, …), not the picks.
    const errors: Partial<Record<string, string>> = form.errors;
    const vehicle = form.data.vehicle;
    const seats = vehicle?.id == null ? null : seatsOf(vehicle.id);
    const jobClash =
        vehicle?.id == null || jobWarning === undefined
            ? null
            : jobWarning(
                  vehicle.id,
                  form.data.pickup_time === '' ? null : form.data.pickup_time,
              );
    const isNewVehicle =
        vehicle !== null && pickStatus(vehicle, vehicleOptions) === 'new';
    const isNewDriver =
        form.data.driver !== null &&
        pickStatus(form.data.driver, driverOptions) === 'new';

    const submit = () => {
        form.transform((data) => {
            const picked = pickFields(data.vehicle);
            const driver = pickFields(data.driver);

            return {
                transfer_ids: data.transfer_ids,
                transfer_vehicle_id: picked.id,
                transfer_vehicle_name: picked.name,
                transfer_driver_id: driver.id,
                transfer_driver_name: driver.name,
                // Only a new van or driver takes the plate or phone.
                transfer_vehicle_registration: isNewVehicle
                    ? data.vehicle_registration
                    : null,
                transfer_driver_phone: isNewDriver ? data.driver_phone : null,
                pickup_time: data.pickup_time === '' ? null : data.pickup_time,
            };
        });
        form.put(run.url(), {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                onDone();
            },
        });
    };

    return (
        <FormOverlay
            variant="dialog"
            size="md"
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description={`${transferIds.length} ${transferIds.length === 1 ? 'transfer' : 'transfers'} · ${pax} pax`}
            errors={form.errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel={submitLabel}
            processing={form.processing}
        >
            <PickRow
                detail={
                    isNewVehicle && (
                        <Field
                            data-invalid={
                                !!errors.transfer_vehicle_registration
                            }
                        >
                            <FieldLabel htmlFor="run-plate">
                                Plate (optional)
                            </FieldLabel>
                            <Input
                                id="run-plate"
                                maxLength={30}
                                placeholder="e.g. SAB 1234 A"
                                value={form.data.vehicle_registration}
                                onChange={(event) =>
                                    form.setData(
                                        'vehicle_registration',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={
                                    !!errors.transfer_vehicle_registration
                                }
                            />
                            <FieldError>
                                {errors.transfer_vehicle_registration}
                            </FieldError>
                        </Field>
                    )
                }
            >
                <Field
                    data-invalid={
                        !!errors.transfer_vehicle_id ||
                        !!errors.transfer_vehicle_name
                    }
                >
                    <FieldLabel htmlFor="run-vehicle">Vehicle</FieldLabel>
                    <TransportPicker
                        id="run-vehicle"
                        name="vehicle"
                        options={vehicleOptions}
                        placeholder="Not set. Type to add a van."
                        value={form.data.vehicle}
                        onValueChange={(value) =>
                            form.setData('vehicle', value)
                        }
                        invalid={
                            !!errors.transfer_vehicle_id ||
                            !!errors.transfer_vehicle_name
                        }
                    />
                    {seats !== null && pax > seats && (
                        <FieldDescription className="text-warning">
                            {pax} pax on {seats} seats.
                        </FieldDescription>
                    )}
                    {jobClash !== null && (
                        <FieldDescription className="text-warning">
                            {jobClash}
                        </FieldDescription>
                    )}
                    {isNewVehicle && (
                        <FieldDescription>
                            New vans have no seat limit. Add seats in Settings ›
                            Transportation.
                        </FieldDescription>
                    )}
                    <FieldError>
                        {errors.transfer_vehicle_id ??
                            errors.transfer_vehicle_name}
                    </FieldError>
                </Field>
            </PickRow>
            <PickRow
                detail={
                    isNewDriver && (
                        <Field data-invalid={!!errors.transfer_driver_phone}>
                            <FieldLabel htmlFor="run-phone">
                                Phone (optional)
                            </FieldLabel>
                            <PhoneInput
                                id="run-phone"
                                value={form.data.driver_phone}
                                onChange={(value) =>
                                    form.setData('driver_phone', value)
                                }
                                invalid={!!errors.transfer_driver_phone}
                            />
                            <FieldError>
                                {errors.transfer_driver_phone}
                            </FieldError>
                        </Field>
                    )
                }
            >
                <Field
                    data-invalid={
                        !!errors.transfer_driver_id ||
                        !!errors.transfer_driver_name
                    }
                >
                    <FieldLabel htmlFor="run-driver">Driver</FieldLabel>
                    <TransportPicker
                        id="run-driver"
                        name="driver"
                        options={driverOptions}
                        placeholder="Not set. Type to add a driver."
                        value={form.data.driver}
                        onValueChange={(value) => form.setData('driver', value)}
                        invalid={
                            !!errors.transfer_driver_id ||
                            !!errors.transfer_driver_name
                        }
                    />
                    <FieldError>
                        {errors.transfer_driver_id ??
                            errors.transfer_driver_name}
                    </FieldError>
                </Field>
            </PickRow>
            <Field data-invalid={!!form.errors.pickup_time}>
                <FieldLabel htmlFor="run-time">
                    Pick-up time (optional)
                </FieldLabel>
                <Input
                    id="run-time"
                    type="time"
                    value={form.data.pickup_time}
                    onChange={(event) =>
                        form.setData('pickup_time', event.target.value)
                    }
                    aria-invalid={!!form.errors.pickup_time}
                />
                <FieldDescription>
                    One time for everyone on the run. Leave empty to keep each
                    transfer&apos;s own time. The charge does not change.
                </FieldDescription>
                <FieldError>{form.errors.pickup_time}</FieldError>
            </Field>
        </FormOverlay>
    );
}
