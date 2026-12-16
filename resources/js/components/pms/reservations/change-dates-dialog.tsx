import { useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { useEffect, useState } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { formatDate } from '@/components/pms/date-text';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyText } from '@/components/pms/money-text';
import { MultiSelectWithAll } from '@/components/pms/multi-select-with-all';
import {
    datesUnits,
    lockedArrivalNote,
    mainDatesUnits,
    sameStay,
    shortList,
} from '@/components/pms/reservations/change-dates-units';
import type { PickedUnit } from '@/components/pms/reservations/change-dates-units';
import { useUnitPreview } from '@/components/pms/reservations/use-unit-preview';
import {
    StayEffectsList,
    stayChoicesPayload,
} from '@/components/pms/stay-effects-list';
import type { StayChoice } from '@/components/pms/stay-effects-list';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Textarea } from '@/components/ui/textarea';
import {
    dates as groupDates,
    datesPreview as groupDatesPreview,
} from '@/routes/reservations';
import { dates, datesPreview } from '@/routes/reservations/units';

type Unit = App.Data.Reservations.ReservationUnitData;
type UnitOption = App.Data.Reservations.ReservationUnitOptionData;
type Preview = App.Data.Reservations.UnitDatesPreviewData;
type GroupPreview = App.Data.Reservations.GroupDatesPreviewData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    /** The unit whose menu opened the form. Not given from the group button. */
    unit?: Unit;
    /** Every unit of the reservation. With two or more that can change together, the form has a Units field. */
    units?: UnitOption[];
    canWaiveFees: boolean;
    canOverrideRestrictions: boolean;
    /** Opens Check in. Given when the user may check in: an arrival moved to yesterday then saves and goes on to it. */
    onCheckIn?: () => void;
    currency: App.Data.Property.CurrencyData | null;
};

function nextDay(value: string): string {
    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(year, month - 1, day + 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function ChangeDatesForm({
    open,
    onOpenChange,
    reservationId,
    unit,
    units = [],
    canWaiveFees,
    canOverrideRestrictions,
    onCheckIn,
    currency,
}: Props) {
    const choices = datesUnits(units);
    // The only unit that can change has no Units field.
    const pickable =
        unit === undefined ||
        (choices.length > 1 && choices.some((one) => one.id === unit.id));
    const start = unit === undefined ? mainDatesUnits(choices) : [unit];
    const form = useForm({
        unit_ids: start.map((one) => one.id),
        arrival_date: start[0]?.arrival ?? '',
        departure_date: start[0]?.departure ?? '',
        do_not_charge: false,
        reason: '',
        restriction_override_reason: '',
        expected_fee: '',
    });
    const { data, errors } = form;
    const unitIds = data.unit_ids;
    const picked: PickedUnit[] = pickable
        ? choices.filter((one) => unitIds.includes(one.id))
        : start;
    const together = picked.length > 1;
    const lockedNote = lockedArrivalNote(picked);
    const locked = lockedNote !== null;
    const sameArrival = picked.every(
        (one) => one.arrival === picked[0].arrival,
    );
    // A locked arrival is each unit's own. The typed one stays in the form for when the checked-in units are removed.
    const arrival = locked ? picked[0].arrival : data.arrival_date;
    const lastArrival = locked
        ? picked.reduce(
              (last, one) => (one.arrival > last ? one.arrival : last),
              '',
          )
        : data.arrival_date;
    const complete =
        picked.length > 0 && arrival !== '' && data.departure_date !== '';
    const key = { reservation: reservationId, unit: picked[0]?.id ?? 0 };
    const {
        preview: unitPreview,
        isCurrent: isUnitCurrent,
        reload,
    } = useUnitPreview<Preview>(
        datesPreview.url(key),
        open && complete && !together,
        {
            arrival_date: arrival,
            departure_date: data.departure_date,
        },
        300,
    );

    const { preview: groupAnswer, isCurrent: isGroupCurrent } =
        useUnitPreview<GroupPreview>(
            groupDatesPreview.url({ reservation: reservationId }),
            open && complete && together,
            {
                unit_ids: unitIds,
                arrival_date: arrival,
                keep_arrival: locked ? '1' : '0',
                departure_date: data.departure_date,
            },
            300,
        );
    // One unit has its own preview, with the fee and the earlier arrival. Both have the totals.
    const preview = together || !complete ? null : unitPreview;
    const groupPreview =
        together &&
        complete &&
        groupAnswer !== null &&
        (groupAnswer.error !== null ||
            (groupAnswer.lines.length === picked.length &&
                groupAnswer.lines.every((line) =>
                    unitIds.includes(line.unitId),
                )))
            ? groupAnswer
            : null;
    const shown = groupPreview ?? preview;
    const lines = groupPreview?.lines ?? [];
    const refused = lines.filter((line) => line.error !== null);
    const sameError =
        refused.length === lines.length &&
        refused.every((line) => line.error === refused[0].error);
    const needRoom = lines.filter((line) => line.needsRoom);
    // Staff choices for the activities and add-ons belong to the dates they were made for: new dates start again from
    // the suggestions.
    const datesKey = JSON.stringify([unitIds, arrival, data.departure_date]);
    const [choiceState, setChoiceState] = useState<{
        key: string;
        choices: Record<string, StayChoice>;
    }>({ key: '', choices: {} });
    const stayChoices = choiceState.key === datesKey ? choiceState.choices : {};

    useEffect(() => {
        if (errors.expected_fee) {
            reload();
        }
        // Ask again only when the server says the fee changed.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [errors.expected_fee]);

    const unchanged = picked.every((one) =>
        sameStay(one, {
            arrival: locked ? one.arrival : arrival,
            departure: data.departure_date,
        }),
    );
    const mixedDates = picked.some((one) =>
        locked
            ? one.departure !== picked[0].departure
            : !sameStay(one, picked[0]),
    );
    const hasFee = preview?.fee != null && Number(preview.fee) > 0;
    const showWaive = canWaiveFees && preview?.isEarlyDeparture && hasFee;
    const ready =
        complete &&
        !unchanged &&
        (together ? isGroupCurrent : isUnitCurrent) &&
        shown !== null &&
        shown.error === null &&
        refused.length === 0;
    const thenCheckIn =
        onCheckIn !== undefined &&
        picked[0]?.id === unit?.id &&
        preview?.arrivedEarlier === true;

    const submit = () => {
        form.transform((values) => ({
            ...values,
            arrival_date: arrival,
            keep_arrival: locked,
            do_not_charge: Boolean(showWaive) && values.do_not_charge,
            restriction_override_reason: shown?.restricted
                ? values.restriction_override_reason
                : '',
            expected_fee: preview?.isEarlyDeparture ? (preview.fee ?? '') : '',
            stay_choices: stayChoicesPayload(
                shown?.stayEffects ?? [],
                stayChoices,
            ),
        }));
        const url = together
            ? groupDates.url({ reservation: reservationId })
            : dates.url(key);
        form.put(url, {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: () => {
                onOpenChange(false);

                if (thenCheckIn) {
                    onCheckIn?.();
                }
            },
        });
    };

    const difference = Number(shown?.difference ?? 0);

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={
                pickable ? 'Change dates' : `Change dates · ${unit?.roomType}`
            }
            description={
                pickable
                    ? locked
                        ? 'The picked units get the same departure.'
                        : 'The picked units get the same arrival and departure.'
                    : (unit?.primaryGuest ?? 'No primary guest')
            }
            errors={errors}
            onSubmit={submit}
            submitLabel={
                thenCheckIn
                    ? 'Save and check in'
                    : together
                      ? `Save dates · ${picked.length} units`
                      : 'Save dates'
            }
            processing={form.processing}
            submitDisabled={!ready}
        >
            {pickable && (
                <Field data-invalid={!!errors.unit_ids}>
                    <FieldLabel htmlFor="dates-unit_ids">Units</FieldLabel>
                    <MultiSelectWithAll
                        id="dates-unit_ids"
                        name="unit_ids"
                        choices={choices.map((one) => ({
                            id: one.id,
                            label: one.label,
                        }))}
                        allLabel="All units"
                        placeholder="Choose the units, e.g. F1, F2"
                        emptyLabel="No matching units."
                        value={unitIds}
                        onValueChange={(value) =>
                            form.setData('unit_ids', value)
                        }
                        invalid={!!errors.unit_ids}
                    />
                    {mixedDates && (
                        <p className="text-sm text-warning-text">
                            {locked
                                ? 'These units have different departures now. All of them get the departure below.'
                                : 'These units have different dates now. All of them get the dates below.'}
                        </p>
                    )}
                    <FieldError>{errors.unit_ids}</FieldError>
                </Field>
            )}
            <Field data-invalid={!!errors.arrival_date}>
                <FieldLabel htmlFor="dates-arrival_date">Arrival</FieldLabel>
                {locked ? (
                    <>
                        <InputGroup>
                            <InputGroupInput
                                id="dates-arrival_date"
                                value={
                                    sameArrival
                                        ? formatDate(arrival)
                                        : 'Different dates'
                                }
                                aria-describedby="dates-arrival_note"
                                disabled
                                readOnly
                            />
                            <InputGroupAddon align="inline-end">
                                <Lock aria-hidden />
                            </InputGroupAddon>
                        </InputGroup>
                        <FieldDescription id="dates-arrival_note">
                            {lockedNote}
                        </FieldDescription>
                    </>
                ) : (
                    <DatePicker
                        id="dates-arrival_date"
                        value={data.arrival_date}
                        onChange={(value) => {
                            form.setData('arrival_date', value);

                            if (value >= data.departure_date) {
                                form.setData('departure_date', '');
                            }
                        }}
                        aria-invalid={!!errors.arrival_date}
                    />
                )}
                {preview?.arrivedEarlier && (
                    <FieldDescription>
                        Before the booked arrival. Use this when the guest came
                        on this date and was not checked in.
                        {thenCheckIn && ' You check them in next.'}
                    </FieldDescription>
                )}
                <FieldError>{errors.arrival_date}</FieldError>
            </Field>
            <Field data-invalid={!!errors.departure_date}>
                <FieldLabel htmlFor="dates-departure_date">
                    Departure
                </FieldLabel>
                <DatePicker
                    id="dates-departure_date"
                    value={data.departure_date}
                    min={lastArrival ? nextDay(lastArrival) : undefined}
                    onChange={(value) => form.setData('departure_date', value)}
                    aria-invalid={!!errors.departure_date}
                />
                {shown !== null &&
                    shown.error === null &&
                    shown.nights !== null && (
                        <FieldDescription>
                            {shown.nights}{' '}
                            {shown.nights === 1 ? 'night' : 'nights'}
                        </FieldDescription>
                    )}
                <FieldError>{errors.departure_date}</FieldError>
            </Field>
            {shown?.error != null && (
                <p className="text-sm text-destructive">{shown.error}</p>
            )}
            {refused.length > 0 &&
                (sameError ? (
                    <p className="text-sm text-destructive">
                        {refused[0].error}
                    </p>
                ) : (
                    <ul className="flex flex-col gap-1 text-sm text-destructive">
                        {refused.slice(0, 3).map((line) => (
                            <li key={line.unitId}>
                                {line.label}: {line.error}
                            </li>
                        ))}
                        {refused.length > 3 && (
                            <li>+{refused.length - 3} more</li>
                        )}
                    </ul>
                ))}
            {needRoom.length > 0 && (
                <p className="text-sm text-warning-text">
                    {needRoom.length === 1
                        ? '1 unit needs another room: '
                        : `${needRoom.length} units need another room: `}
                    {shortList(needRoom.map((line) => line.label))}
                </p>
            )}
            {shown !== null && shown.newTotal !== null && !unchanged && (
                <dl className="flex flex-col gap-1 rounded-lg border p-3 text-sm">
                    <div className="flex justify-between gap-4">
                        <dt className="text-muted-foreground">Was</dt>
                        <dd>
                            <MoneyText
                                amount={shown.previousTotal ?? '0'}
                                currency={currency}
                            />
                        </dd>
                    </div>
                    <div className="flex justify-between gap-4">
                        <dt className="text-muted-foreground">Now</dt>
                        <dd>
                            <MoneyText
                                amount={shown.newTotal}
                                currency={currency}
                            />
                        </dd>
                    </div>
                    <div className="flex justify-between gap-4 font-medium">
                        <dt>Difference</dt>
                        <dd>
                            {difference > 0 && '+ '}
                            {difference < 0 && '- '}
                            <MoneyText
                                amount={String(Math.abs(difference))}
                                currency={currency}
                            />
                        </dd>
                    </div>
                    {preview?.arrivedEarlier && (
                        <p className="text-muted-foreground">
                            The nights before the booked arrival keep the booked
                            price.
                        </p>
                    )}
                </dl>
            )}
            {shown !== null && !unchanged && (
                <StayEffectsList
                    effects={shown.stayEffects}
                    choices={stayChoices}
                    onChoiceChange={(key, choice) =>
                        setChoiceState({
                            key: datesKey,
                            choices: { ...stayChoices, [key]: choice },
                        })
                    }
                    errors={errors as Record<string, string | undefined>}
                />
            )}
            {preview?.isEarlyDeparture && !unchanged && (
                <div className="flex flex-col gap-1 text-sm">
                    <span className="font-medium">
                        Shorter stay · early departure policy
                    </span>
                    <div className="flex justify-between gap-4">
                        <span className="text-muted-foreground">Fee</span>
                        <span className="font-medium">
                            {hasFee ? (
                                <>
                                    <MoneyText
                                        amount={preview.fee ?? '0'}
                                        currency={currency}
                                    />{' '}
                                    <span className="font-normal text-muted-foreground">
                                        + tax
                                    </span>
                                </>
                            ) : (
                                'No charge'
                            )}
                        </span>
                    </div>
                    <FieldError>{errors.expected_fee}</FieldError>
                </div>
            )}
            {showWaive && (
                <>
                    <FieldLabel htmlFor="dates-do_not_charge">
                        <Field orientation="horizontal">
                            <Checkbox
                                id="dates-do_not_charge"
                                checked={data.do_not_charge}
                                onCheckedChange={(checked) =>
                                    form.setData('do_not_charge', checked)
                                }
                            />
                            <FieldContent>
                                <span className="text-sm font-medium">
                                    Do not charge
                                </span>
                                <FieldDescription>
                                    The fee is not posted to the folio. This is
                                    logged with your name.
                                </FieldDescription>
                            </FieldContent>
                        </Field>
                    </FieldLabel>
                    <Field data-invalid={!!errors.reason}>
                        <FieldLabel htmlFor="dates-reason">Reason</FieldLabel>
                        <Textarea
                            id="dates-reason"
                            value={data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            maxLength={500}
                            rows={2}
                            placeholder={
                                data.do_not_charge
                                    ? 'Required with Do not charge'
                                    : 'Optional'
                            }
                            aria-invalid={!!errors.reason}
                        />
                        <FieldError>{errors.reason}</FieldError>
                    </Field>
                </>
            )}
            {shown?.restricted &&
                (canOverrideRestrictions ? (
                    <Field data-invalid={!!errors.restriction_override_reason}>
                        <FieldLabel htmlFor="dates-restriction_override_reason">
                            Restriction override reason
                        </FieldLabel>
                        <Textarea
                            id="dates-restriction_override_reason"
                            value={data.restriction_override_reason}
                            onChange={(event) =>
                                form.setData(
                                    'restriction_override_reason',
                                    event.target.value,
                                )
                            }
                            maxLength={500}
                            rows={2}
                            aria-invalid={!!errors.restriction_override_reason}
                        />
                        <FieldDescription>
                            The new nights break a rate restriction. A reason
                            lets you change the dates anyway.
                        </FieldDescription>
                        <FieldError>
                            {errors.restriction_override_reason}
                        </FieldError>
                    </Field>
                ) : (
                    <p className="text-sm text-destructive">
                        The new nights break a rate restriction. Ask someone who
                        may book past restrictions.
                    </p>
                ))}
        </FormOverlay>
    );
}

/**
 * Change dates, Extend stay and Early departure in one form. The price difference and the early departure fee come
 * from the server as the dates change. A checked-in unit can change only its departure, and so can every unit picked
 * with it.
 *
 * In a group the form has a Units field, so staff can go from one unit to several without closing it: a unit's menu
 * picks that unit, and the group button picks the units on the group's main dates. One picked unit saves as before,
 * several save together, all or nothing. See docs/18-front-desk/01-check-in-and-check-out.md#change-the-dates-of-a-group.
 */
export function ChangeDatesDialog(props: Props) {
    return <ChangeDatesForm key={useFreshOnOpen(props.open)} {...props} />;
}
