import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { DateText } from '@/components/pms/date-text';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyText } from '@/components/pms/money-text';
import { SearchableSelect } from '@/components/pms/searchable-select';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/reservations/trip/stays';
import { addDays } from './booking-lines';
import { stayPlans, stayRoomTypes } from './package-booking';
import { StayRangePicker } from './stay-range-picker';
import { useNightAvailability, useStayQuotes } from './use-trip-stays';

type Options = App.Data.Packages.AddTripStayOptionsData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    reference: string;
    options?: Options | null;
    currency: App.Data.Property.CurrencyData | null;
};

/** The first night the new stay can start by default: the day the last live stay ends. */
function lastDeparture(options: Options | null | undefined): string {
    return (options?.stays ?? []).reduce(
        (last, stay) => (stay.departure > last ? stay.departure : last),
        '',
    );
}

function AddTripStayForm({
    open,
    onOpenChange,
    reservationId,
    reference,
    options,
    currency,
}: Props) {
    useFormOptions(open, options !== undefined, 'addTripStayOptions');

    const form = useForm({
        property_id: '',
        rate_plan_id: '',
        room_type_id: '',
        arrival_date: '',
        departure_date: '',
    });
    const { data, errors } = form;
    const lodges = options?.lodges ?? [];
    const lodge = lodges.find((item) => String(item.id) === data.property_id);
    const plan = stayPlans(lodge).find(
        (item) => String(item.id) === data.rate_plan_id,
    );
    const roomTypes = stayRoomTypes(lodge, data.rate_plan_id);
    const rooms = options?.rooms ?? [];
    const availability = useNightAvailability();
    // Until staff change a field, the defaults follow each fresh load of the options (the trip may have a new stay).
    const [picked, setPicked] = useState(false);

    // Start with this lodge's first plan and room type, the day the trip's last stay ends.
    useEffect(() => {
        if (!options || picked) {
            return;
        }

        const first = options.lodges[0];
        const firstPlan = stayPlans(first)[0];
        const last = lastDeparture(options);
        const arrival = last > options.today ? last : options.today;

        if (!first) {
            return;
        }

        form.setData({
            property_id: String(first.id),
            rate_plan_id: firstPlan ? String(firstPlan.id) : '',
            room_type_id:
                stayRoomTypes(first, firstPlan ? String(firstPlan.id) : '')[0]
                    ?.value ?? '',
            arrival_date: arrival,
            departure_date: arrival
                ? addDays(arrival, firstPlan?.fixedNights ?? 1)
                : '',
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [options]);

    useEffect(() => {
        if (lodge && data.arrival_date) {
            availability.ensure(lodge.code, data.arrival_date);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [lodge?.code, data.arrival_date]);

    const quotes = useStayQuotes(
        lodge
            ? [
                  {
                      key: 'stay',
                      code: lodge.code,
                      ratePlanId: data.rate_plan_id,
                      roomTypeId: data.room_type_id,
                      arrival: data.arrival_date,
                      departure: data.departure_date,
                      rooms: rooms.map((room) => ({
                          adults: room.adults,
                          childAges: room.childAges,
                          roomTypeId: data.room_type_id,
                          isBed: lodge.roomTypes.some(
                              (roomType) =>
                                  String(roomType.id) === data.room_type_id &&
                                  roomType.isBed,
                          ),
                      })),
                  },
              ]
            : [],
    );
    const quote = quotes.stay;
    const overlaps = (options?.stays ?? []).filter(
        (stay) =>
            data.arrival_date !== '' &&
            data.departure_date !== '' &&
            data.arrival_date < stay.departure &&
            stay.arrival < data.departure_date,
    );
    const soldOut =
        lodge && data.room_type_id
            ? availability.soldOut(lodge.code, data.room_type_id, rooms.length)
            : new Set<string>();
    const freeLabel = (roomTypeId: string): string => {
        const free = lodge
            ? availability.freeForStay(
                  lodge.code,
                  roomTypeId,
                  data.arrival_date,
                  data.departure_date,
              )
            : null;

        return free === null
            ? ''
            : free === 0
              ? ' · Sold out'
              : ` · ${free} free`;
    };

    const pickLodge = (value: string) => {
        setPicked(true);
        const next = lodges.find((item) => String(item.id) === value);
        const nextPlan = stayPlans(next)[0];

        form.setData({
            ...data,
            property_id: value,
            rate_plan_id: nextPlan ? String(nextPlan.id) : '',
            room_type_id:
                stayRoomTypes(next, nextPlan ? String(nextPlan.id) : '')[0]
                    ?.value ?? '',
        });
    };

    const pickPlan = (value: string) => {
        setPicked(true);
        const nextPlan = stayPlans(lodge).find(
            (item) => String(item.id) === value,
        );
        const types = stayRoomTypes(lodge, value);

        form.setData({
            ...data,
            rate_plan_id: value,
            room_type_id: types.some((type) => type.value === data.room_type_id)
                ? data.room_type_id
                : (types[0]?.value ?? ''),
            departure_date:
                nextPlan?.fixedNights && data.arrival_date
                    ? addDays(data.arrival_date, nextPlan.fixedNights)
                    : data.departure_date,
        });
    };

    const submit = () => {
        form.post(store.url({ reservation: reservationId }), {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title="Add stay to trip"
            description={`${reference}: the new stay gets this booking's rooms and guests, and is priced on its own lodge's rate plan.`}
            errors={errors}
            onSubmit={submit}
            submitLabel="Add stay"
            processing={form.processing}
            loading={options === undefined}
        >
            <Field data-invalid={!!errors.property_id}>
                <FieldLabel htmlFor="trip-stay-lodge">Lodge</FieldLabel>
                <SearchableSelect
                    id="trip-stay-lodge"
                    options={lodges.map((item) => ({
                        value: String(item.id),
                        label: item.name,
                    }))}
                    value={data.property_id}
                    onValueChange={pickLodge}
                    clearable={false}
                />
                <FieldError>{errors.property_id}</FieldError>
            </Field>
            <Field data-invalid={!!errors.rate_plan_id}>
                <FieldLabel htmlFor="trip-stay-plan">Rate plan</FieldLabel>
                <SearchableSelect
                    id="trip-stay-plan"
                    options={stayPlans(lodge).map((item) => ({
                        value: String(item.id),
                        label: item.name,
                    }))}
                    value={data.rate_plan_id}
                    onValueChange={pickPlan}
                    clearable={false}
                />
                <FieldError>{errors.rate_plan_id}</FieldError>
            </Field>
            <Field data-invalid={!!errors.arrival_date || overlaps.length > 0}>
                <FieldLabel>Dates</FieldLabel>
                <StayRangePicker
                    aria-label="New stay dates"
                    arrival={data.arrival_date}
                    departure={data.departure_date}
                    min={options?.today ?? ''}
                    soldOut={soldOut}
                    fixedNights={plan?.fixedNights ?? null}
                    invalid={overlaps.length > 0}
                    onChange={(arrival, departure) => {
                        setPicked(true);
                        form.setData({
                            ...data,
                            arrival_date: arrival,
                            departure_date: departure,
                        });
                    }}
                    onMonthShown={(month) =>
                        lodge && availability.ensure(lodge.code, month)
                    }
                />
                {overlaps.length > 0 ? (
                    <FieldError>
                        Overlaps {overlaps[0].name} (
                        <DateText date={overlaps[0].arrival} /> →{' '}
                        <DateText date={overlaps[0].departure} />)
                    </FieldError>
                ) : (
                    <FieldDescription>
                        Before the first stay, after the last, or in a gap.
                        Sold-out nights are struck through.
                    </FieldDescription>
                )}
                <FieldError>
                    {errors.arrival_date ?? errors.departure_date}
                </FieldError>
            </Field>
            <Field data-invalid={!!errors.room_type_id}>
                <FieldLabel htmlFor="trip-stay-room-type">Room type</FieldLabel>
                <SearchableSelect
                    id="trip-stay-room-type"
                    options={roomTypes.map((type) => ({
                        value: type.value,
                        label: `${type.label}${freeLabel(type.value)}`,
                    }))}
                    value={data.room_type_id}
                    onValueChange={(value) => {
                        setPicked(true);
                        form.setData('room_type_id', value);
                    }}
                    clearable={false}
                />
                <FieldDescription>
                    {rooms.length === 1
                        ? 'One room, with the same guests.'
                        : `${rooms.length} rooms, each with the same guests.`}
                </FieldDescription>
                <FieldError>{errors.room_type_id}</FieldError>
            </Field>
            <div className="flex items-center justify-between text-sm">
                <span className="text-muted-foreground">Stay price</span>
                {quote?.loading ? (
                    <Spinner />
                ) : quote?.error ? (
                    <span className="text-destructive">{quote.error}</span>
                ) : quote?.total ? (
                    <span className="font-medium tabular-nums">
                        <MoneyText amount={quote.total} currency={currency} />
                    </span>
                ) : (
                    <span>—</span>
                )}
            </div>
        </FormOverlay>
    );
}

/**
 * Add stay to trip, from the reservation page: one more stay at a lodge the user can book, on its own rate plan and
 * dates, with this booking's rooms and guests. The lodges, rooms and the trip's stays load when the Dialog opens; the
 * price and free rooms show while picking. A reservation in no trip becomes the lead of a new trip.
 */
export function AddTripStayDialog(props: Props) {
    return <AddTripStayForm key={useFreshOnOpen(props.open)} {...props} />;
}
