import { useForm } from '@inertiajs/react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { TransportPicker } from '@/components/pms/transport-picker';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { pickFields, pickOf, pickStatus } from '@/lib/transport-picks';
import type { TransportPick, TransportPickOption } from '@/lib/transport-picks';
import { store, update } from '@/routes/transfers/jobs';

type Job = App.Data.Transfers.VanJobData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    date: string;
    /** The date in words for the title, for example "11 Nov". */
    dateLabel: string;
    vehicles: TransportPickOption[];
    drivers: TransportPickOption[];
    /** From `RunJobType::options()`. */
    jobTypes: EnumOption[];
    /** The job to edit. Without it the Dialog adds one. */
    job?: Job | null;
};

/**
 * Add job on the Transfers page: a van and driver going out without guests (`SaveVanJob`). Edit opens the same Dialog
 * with the job's values. Vehicle and Driver are type-or-create pickers. There is no Type: vans have no extra trips.
 * See docs/24-transportation/09-transfers-page.md#van-jobs.
 */
export function VanJobDialog(props: Props) {
    return <VanJobForm key={useFreshOnOpen(props.open)} {...props} />;
}

function VanJobForm({
    open,
    onOpenChange,
    date,
    dateLabel,
    vehicles,
    drivers,
    jobTypes,
    job = null,
}: Props) {
    const form = useForm<{
        date: string;
        job_type: string;
        leaves_at: string;
        vehicle: TransportPick | null;
        driver: TransportPick | null;
        note: string;
    }>({
        date,
        job_type: job?.jobType ?? '',
        leaves_at: job?.leavesAt ?? '',
        vehicle: pickOf(job?.vehicleId ?? null, vehicles),
        driver: pickOf(job?.driverId ?? null, drivers),
        note: job?.note ?? '',
    });
    // The server names the fields it sends (`transfer_vehicle_id`, …), not the picks.
    const errors: Partial<Record<string, string>> = form.errors;
    const vehicleError =
        errors.transfer_vehicle_id ?? errors.transfer_vehicle_name;
    const driverError =
        errors.transfer_driver_id ?? errors.transfer_driver_name;
    const isNewVehicle =
        form.data.vehicle !== null &&
        pickStatus(form.data.vehicle, vehicles) === 'new';

    const submit = () => {
        form.transform((data) => {
            const vehicle = pickFields(data.vehicle);
            const driver = pickFields(data.driver);

            return {
                date: data.date,
                job_type: data.job_type,
                leaves_at: data.leaves_at,
                transfer_vehicle_id: vehicle.id,
                transfer_vehicle_name: vehicle.name,
                transfer_driver_id: driver.id,
                transfer_driver_name: driver.name,
                note: data.note,
            };
        });

        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (job) {
            form.put(update.url({ run: job.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open={open}
            onOpenChange={onOpenChange}
            title={
                job ? `Edit van job · ${dateLabel}` : `Add job · ${dateLabel}`
            }
            description="A van and driver going out without guests, such as for fuel, supplies or staff."
            errors={form.errors}
            onSubmit={submit}
            submitLabel={job ? 'Save' : 'Add'}
            processing={form.processing}
            submitDisabled={
                form.data.job_type === '' ||
                form.data.leaves_at === '' ||
                (form.data.job_type === 'other' && form.data.note.trim() === '')
            }
        >
            <Field data-invalid={!!form.errors.job_type}>
                <FieldLabel htmlFor="van-job-type">Job</FieldLabel>
                <EnumSelect
                    id="van-job-type"
                    options={jobTypes}
                    placeholder="Choose a job"
                    value={form.data.job_type}
                    onValueChange={(value) => form.setData('job_type', value)}
                    aria-invalid={!!form.errors.job_type}
                />
                <FieldError>{form.errors.job_type}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.leaves_at}>
                <FieldLabel htmlFor="van-job-leaves">Leaves</FieldLabel>
                <Input
                    id="van-job-leaves"
                    type="time"
                    value={form.data.leaves_at}
                    onChange={(event) =>
                        form.setData('leaves_at', event.target.value)
                    }
                    aria-invalid={!!form.errors.leaves_at}
                />
                <FieldError>{form.errors.leaves_at}</FieldError>
            </Field>
            <Field data-invalid={!!vehicleError}>
                <FieldLabel htmlFor="van-job-vehicle">Vehicle</FieldLabel>
                <TransportPicker
                    id="van-job-vehicle"
                    name="vehicle"
                    options={vehicles}
                    placeholder="Not set. Type to add a van."
                    value={form.data.vehicle}
                    onValueChange={(value) => form.setData('vehicle', value)}
                    invalid={!!vehicleError}
                />
                {isNewVehicle && (
                    <FieldDescription>
                        New vans have no seat limit. Add seats in Settings ›
                        Transportation.
                    </FieldDescription>
                )}
                <FieldError>{vehicleError}</FieldError>
            </Field>
            <Field data-invalid={!!driverError}>
                <FieldLabel htmlFor="van-job-driver">Driver</FieldLabel>
                <TransportPicker
                    id="van-job-driver"
                    name="driver"
                    options={drivers}
                    placeholder="Not set. Type to add a driver."
                    value={form.data.driver}
                    onValueChange={(value) => form.setData('driver', value)}
                    invalid={!!driverError}
                />
                <FieldError>{driverError}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.note}>
                <FieldLabel htmlFor="van-job-note">
                    {form.data.job_type === 'other'
                        ? 'Note'
                        : 'Note (optional)'}
                </FieldLabel>
                <Input
                    id="van-job-note"
                    placeholder="e.g. Shell Semporna, 2 gas tanks"
                    maxLength={500}
                    value={form.data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                    aria-invalid={!!form.errors.note}
                />
                <FieldError>{form.errors.note}</FieldError>
            </Field>
        </FormOverlay>
    );
}
