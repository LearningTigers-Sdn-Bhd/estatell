import { useForm } from '@inertiajs/react';
import { DatePicker } from '@/components/pms/date-picker';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/reservations/units/extra-beds';

type ExtraBeds = App.Data.ExtraBeds.ReservationExtraBedsData;
type Bed = App.Data.ExtraBeds.UnitExtraBedData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    extraBeds: ExtraBeds;
    /** The bed to change. Null adds one. */
    bed: Bed | null;
    currency: App.Data.Property.CurrencyData | null;
};

/** The date the given number of days after `date` (`Y-m-d`). */
function addDays(date: string, days: number): string {
    const next = new Date(`${date}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + days);

    return next.toISOString().slice(0, 10);
}

/** How many are free on every night of the range, from the nights the server sent. */
function freeBetween(
    free: Record<string, number>,
    startsOn: string,
    endsOn: string,
): number | null {
    const nights = Object.entries(free).filter(
        ([date]) => date >= startsOn && date < endsOn,
    );

    return nights.length === 0
        ? null
        : Math.min(...nights.map(([, count]) => count));
}

function ExtraBedForm({
    open,
    onOpenChange,
    reservationId,
    extraBeds,
    bed,
    currency,
}: Props) {
    const { options, units, today } = extraBeds;
    const firstUnit = units.find((unit) => unit.id === bed?.unitId) ?? units[0];
    const firstNight = (arrival: string) => (arrival > today ? arrival : today);
    const form = useForm({
        unit_id: String(firstUnit?.id ?? ''),
        extra_bed_id: String(bed?.extraBedId ?? options[0]?.id ?? ''),
        starts_on:
            bed?.startsOn ?? (firstUnit ? firstNight(firstUnit.arrival) : ''),
        ends_on: bed?.endsOn ?? firstUnit?.departure ?? '',
        unit_amount: bed?.unitAmount ?? options[0]?.amount ?? '',
        // A guest id, or `none`, `adult` or `child`.
        sleeper: bed?.unitGuestId ? String(bed.unitGuestId) : 'none',
        child_age: '',
    });
    const { data, errors } = form;
    const unit = units.find((one) => String(one.id) === data.unit_id);
    const type = options.find((one) => String(one.id) === data.extra_bed_id);
    const free =
        bed === null && type
            ? freeBetween(type.free, data.starts_on, data.ends_on)
            : null;
    const chargesRoomRate =
        (data.sleeper === 'adult' && unit?.takesAdult) ||
        (data.sleeper === 'child' && unit?.takesChild);

    const submit = () => {
        form.transform((values) => {
            const isGuest = !['none', 'adult', 'child'].includes(
                values.sleeper,
            );

            return {
                ...values,
                sleeper: isGuest ? 'guest' : values.sleeper,
                unit_guest_id: isGuest ? values.sleeper : '',
            };
        });

        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (bed === null) {
            form.post(
                store.url({
                    reservation: reservationId,
                    unit: Number(data.unit_id),
                }),
                options,
            );
        } else {
            form.put(
                update.url({
                    reservation: reservationId,
                    unit: bed.unitId,
                    extraBed: bed.id,
                }),
                options,
            );
        }
    };

    return (
        <FormOverlay
            variant="sheet"
            open={open}
            onOpenChange={onOpenChange}
            title={bed === null ? 'Add extra bed' : `Change ${bed.name}`}
            description={
                bed === null
                    ? 'Put an extra bed or mattress in a room for some nights of the stay.'
                    : bed.unitLabel
            }
            errors={errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel={bed === null ? 'Add extra bed' : 'Save extra bed'}
            processing={form.processing}
            submitDisabled={unit === undefined || data.extra_bed_id === ''}
        >
            {bed === null && units.length > 1 && (
                <Field>
                    <FieldLabel htmlFor="extra-bed-unit">Room</FieldLabel>
                    <SearchableSelect
                        id="extra-bed-unit"
                        name="unit_id"
                        options={units.map((one) => ({
                            value: String(one.id),
                            label: one.label,
                        }))}
                        value={data.unit_id}
                        onValueChange={(value) => {
                            const next = units.find(
                                (one) => String(one.id) === value,
                            );

                            form.setData((current) => ({
                                ...current,
                                unit_id: value,
                                starts_on: next
                                    ? firstNight(next.arrival)
                                    : current.starts_on,
                                ends_on: next?.departure ?? current.ends_on,
                                sleeper: 'none',
                            }));
                        }}
                        clearable={false}
                    />
                </Field>
            )}
            {bed === null && (
                <Field data-invalid={!!errors.extra_bed_id}>
                    <FieldLabel htmlFor="extra-bed-type">Type</FieldLabel>
                    <SearchableSelect
                        id="extra-bed-type"
                        name="extra_bed_id"
                        options={options.map((one) => ({
                            value: String(one.id),
                            label: one.name,
                        }))}
                        value={data.extra_bed_id}
                        placeholder="Choose a type"
                        invalid={!!errors.extra_bed_id}
                        onValueChange={(value) =>
                            form.setData((current) => ({
                                ...current,
                                extra_bed_id: value,
                                unit_amount:
                                    options.find(
                                        (one) => String(one.id) === value,
                                    )?.amount ?? '',
                            }))
                        }
                        clearable={false}
                    />
                    {free !== null && (
                        <FieldDescription>
                            {free === 0
                                ? 'None is free for all of these nights.'
                                : `${free} free on these nights.`}
                        </FieldDescription>
                    )}
                    <FieldError>{errors.extra_bed_id}</FieldError>
                </Field>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field data-invalid={!!errors.starts_on}>
                    <FieldLabel htmlFor="extra-bed-starts_on">
                        First night
                    </FieldLabel>
                    {bed?.started ? (
                        <Input
                            id="extra-bed-starts_on"
                            value={data.starts_on}
                            readOnly
                        />
                    ) : (
                        <DatePicker
                            id="extra-bed-starts_on"
                            value={data.starts_on}
                            min={unit ? firstNight(unit.arrival) : today}
                            max={unit ? addDays(unit.departure, -1) : undefined}
                            onChange={(value) =>
                                form.setData('starts_on', value)
                            }
                            aria-invalid={!!errors.starts_on}
                        />
                    )}
                    <FieldError>{errors.starts_on}</FieldError>
                </Field>
                <Field data-invalid={!!errors.ends_on}>
                    <FieldLabel htmlFor="extra-bed-ends_on">
                        Take out on
                    </FieldLabel>
                    <DatePicker
                        id="extra-bed-ends_on"
                        value={data.ends_on}
                        min={
                            data.starts_on
                                ? addDays(data.starts_on, 1)
                                : undefined
                        }
                        max={unit?.departure}
                        onChange={(value) => form.setData('ends_on', value)}
                        aria-invalid={!!errors.ends_on}
                    />
                    <FieldError>{errors.ends_on}</FieldError>
                </Field>
            </div>
            <Field data-invalid={!!errors.unit_amount}>
                <FieldLabel htmlFor="extra-bed-unit_amount">
                    Price per night
                </FieldLabel>
                <MoneyInput
                    id="extra-bed-unit_amount"
                    value={data.unit_amount}
                    onChange={(value) => form.setData('unit_amount', value)}
                    currency={currency}
                    invalid={!!errors.unit_amount}
                />
                <FieldDescription>
                    {bed === null
                        ? 'Before tax. Leave empty when it is free.'
                        : 'Before tax. A new price is for nights not charged yet.'}
                </FieldDescription>
                <FieldError>{errors.unit_amount}</FieldError>
            </Field>
            <Field data-invalid={!!errors.sleeper}>
                <FieldLabel htmlFor="extra-bed-sleeper">
                    Who sleeps on it
                </FieldLabel>
                <SearchableSelect
                    id="extra-bed-sleeper"
                    name="sleeper"
                    options={[
                        { value: 'none', label: 'Not set' },
                        ...(unit?.guests ?? []).map((guest) => ({
                            value: String(guest.id),
                            label: guest.name,
                        })),
                        ...(bed === null
                            ? [
                                  {
                                      value: 'adult',
                                      label: 'One more adult',
                                  },
                                  {
                                      value: 'child',
                                      label: 'One more child',
                                  },
                              ]
                            : []),
                    ]}
                    value={data.sleeper}
                    invalid={!!errors.sleeper}
                    onValueChange={(value) => form.setData('sleeper', value)}
                    clearable={false}
                />
                {(data.sleeper === 'adult' || data.sleeper === 'child') && (
                    <FieldDescription>
                        {chargesRoomRate
                            ? 'This room type already takes one more guest, so the room rate may go up too. Check that the guest is not charged twice.'
                            : 'The room rate stays the same. The price of the bed is for this guest.'}{' '}
                        Add their details on the Guests tab.
                    </FieldDescription>
                )}
                <FieldError>{errors.sleeper}</FieldError>
            </Field>
            {data.sleeper === 'child' && (
                <Field data-invalid={!!errors.child_age}>
                    <FieldLabel htmlFor="extra-bed-child_age">
                        Age of the child
                    </FieldLabel>
                    <Input
                        id="extra-bed-child_age"
                        type="number"
                        min={0}
                        max={17}
                        placeholder="e.g. 8"
                        value={data.child_age}
                        onChange={(event) =>
                            form.setData('child_age', event.target.value)
                        }
                        aria-invalid={!!errors.child_age}
                    />
                    <FieldError>{errors.child_age}</FieldError>
                </Field>
            )}
        </FormOverlay>
    );
}

/**
 * Adds an extra bed to a room of the reservation, or changes one: its nights, its price per night and who sleeps on
 * it. The free count is a hint; the server checks the stock when it saves.
 */
export function ExtraBedSheet(props: Props) {
    return <ExtraBedForm key={useFreshOnOpen(props.open)} {...props} />;
}
