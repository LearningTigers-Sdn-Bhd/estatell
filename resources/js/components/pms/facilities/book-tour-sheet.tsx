import { useForm, useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { store as storeDayTrip } from '@/routes/reservations/trip/day-trips';
import {
    quote as quoteRoute,
    store,
    walkIn as storeWalkIn,
} from '@/routes/tours';
import { BookingForCard } from './booking-for-card';
import type { BookingFor } from './booking-for-card';
import { startSession } from './timeline-book-facility-step';

/** The most children one booking takes, as TourRequest allows. */
const MAX_CHILDREN = 30;

type Tour = App.Data.Facilities.TourOptionData;
type Quote = App.Data.Packages.PackageQuoteData;

/** A day trip picked on the New trip page: what the page sends, with the names and price its row shows. */
export type DayTripPick = {
    fields: {
        property_id: number;
        rate_plan_id: string;
        tour_date: string;
        starts_at: string;
        ends_at: string;
        adults: string;
        child_ages: number[];
        override_total: string | null;
        override_reason: string | null;
        notes: string;
    };
    lodgeName: string;
    tourName: string;
    total: string;
};

/**
 * Who the tour is booked for: an event's folio, or a reservation's folio picked in Charge to. A walk-in has no record
 * yet: saving makes a non-room reservation in the guest's name, paid by the guest or by the company picked. A trip takes
 * a day trip at one of its lodges, with a folio of its own; a trip not saved yet has no `reservationId` and takes the
 * pick in `onPick`.
 */
export type TourOwner =
    | {
          type: 'walk-in';
          guestName: string;
          /** E.164 when valid, else as typed; empty when not given. */
          guestPhone: string;
          companyId: number | null;
          defaultDate: string;
          chargeTo: string;
      }
    | {
          type: 'event';
          id: number;
          defaultDate: string;
          /** The tour takes a date of the event only. */
          startsOn: string;
          endsOn: string;
          chargeTo: string;
      }
    | {
          type: 'reservation';
          id: number;
          defaultDate: string;
          chargeToOptions: App.Data.Facilities.ChargeToOptionData[];
      }
    | {
          type: 'trip';
          reservationId?: number;
          onPick?: (pick: DayTripPick) => void;
          /** The lodges with their tours; null while they load. */
          lodges: App.Data.Packages.DayTripLodgeData[] | null;
          defaultDate: string;
          adults: number;
          childAges: number[];
      };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    owner: TourOwner;
    /** The tours of this property. A trip takes them from its lodges. */
    tours?: Tour[];
    currency: App.Data.Property.CurrencyData | null;
    /** The tour starts on this session when it has it, as Book on the Session Sheet does. */
    initialSession?: { startsAt: string; endsAt: string };
    /** The card that names the owner, with **Change**, which goes back to the Book flow's For step. */
    bookingFor?: BookingFor;
    onChangeOwner?: () => void;
};

/** The answer for one tour, date and party (`key`): its price, or the errors of the fields the server refused. */
type Quoted = {
    key: string;
    quote: Quote | null;
    errors: Record<string, string | undefined>;
};

type FormData = {
    property_id: string;
    rate_plan_id: string;
    tour_date: string;
    session: string;
    adults: string;
    children: string;
    child_ages: string[];
    charge_to: string;
    change_price: boolean;
    override_total: string;
    override_reason: string;
    notes: string;
};

const sessionValue = (session: App.Data.Facilities.FacilitySessionData) =>
    `${session.startsAt}-${session.endsAt}`;

/** A unit price inside a label: "1,068.00". */
const amountText = (amount: string) =>
    new Intl.NumberFormat(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(amount));

/** What the description says the tour is for. */
const OWNER_WORDS = {
    reservation: 'this reservation',
    event: 'this event',
    'walk-in': 'a walk-in',
    trip: 'this trip',
};

/** The fields that say who the tour is for. */
const ownerFields = (owner: TourOwner, chargeTo: string) => {
    if (owner.type === 'walk-in') {
        return {
            guest: { full_name: owner.guestName, phone: owner.guestPhone },
            company_id: owner.companyId,
        };
    }

    if (owner.type === 'trip') {
        return {};
    }

    return owner.type === 'reservation'
        ? { reservation_id: owner.id, charge_to: chargeTo }
        : { event_id: owner.id };
};

function BookTourForm({
    open,
    onOpenChange,
    owner,
    tours: ownTours = [],
    currency,
    initialSession,
    bookingFor,
    onChangeOwner,
}: Props) {
    const isReservation = owner.type === 'reservation';
    const trip = owner.type === 'trip' ? owner : null;
    const lodges = trip?.lodges ?? [];
    const first = trip ? lodges[0]?.tours[0] : ownTours[0];
    const firstSession = startSession(first?.sessions ?? [], initialSession);
    const form = useForm<FormData>({
        property_id: lodges[0] ? String(lodges[0].id) : '',
        rate_plan_id: first ? String(first.id) : '',
        tour_date: owner.defaultDate,
        session: firstSession ? sessionValue(firstSession) : '',
        adults: String(trip?.adults ?? 2),
        children: String(trip?.childAges.length ?? 0),
        child_ages: trip?.childAges.map(String) ?? [],
        charge_to: isReservation ? (owner.chargeToOptions[0]?.value ?? '') : '',
        change_price: false,
        override_total: '',
        override_reason: '',
        notes: '',
    });
    const { data } = form;
    const lodge = lodges.find((one) => String(one.id) === data.property_id);
    const tours = trip ? (lodge?.tours ?? []) : ownTours;
    const tour = tours.find((one) => String(one.id) === data.rate_plan_id);
    const agesMissing = data.child_ages.some((age) => !/^\d+$/.test(age));
    const ages = agesMissing ? [] : data.child_ages.map(Number);
    const http = useHttp<
        {
            rate_plan_id: string;
            tour_date: string;
            adults: string;
            child_ages: number[];
        },
        Quote
    >({ rate_plan_id: '', tour_date: '', adults: '', child_ages: [] });
    const [quoted, setQuoted] = useState<Quoted | null>(null);
    const quoteKey = JSON.stringify([
        data.property_id,
        data.rate_plan_id,
        data.tour_date,
        data.adults,
        data.child_ages,
    ]);
    const quotable =
        data.rate_plan_id !== '' &&
        data.tour_date !== '' &&
        data.adults !== '' &&
        !agesMissing;
    // An answer for an earlier tour, date or party is never shown.
    const answer = quotable && quoted?.key === quoteKey ? quoted : null;
    const quote = answer?.quote ?? null;
    const quoting = quotable && answer === null;
    const quoteRefused =
        answer !== null && Object.keys(answer.errors).length > 0;
    const errors: Record<string, string | undefined> = {
        ...form.errors,
        ...answer?.errors,
    };
    const dateError = errors.tour_date ?? errors.booking_date;
    const childError =
        errors.child_ages ??
        Object.entries(errors).find(([field]) =>
            field.startsWith('child_ages.'),
        )?.[1];

    useEffect(() => {
        if (!open || !quotable) {
            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            http.transform(() => ({
                rate_plan_id: data.rate_plan_id,
                tour_date: data.tour_date,
                adults: data.adults,
                child_ages: ages,
            }));
            const settle = (
                quote: Quote | null,
                errors: Quoted['errors'] = {},
            ) => current && setQuoted({ key: quoteKey, quote, errors });
            let refusal: Quoted['errors'] = {};

            // A refused field resolves with no answer, so its errors come from onError.
            // A day trip is priced by the lodge that sells it.
            http.post(lodge ? quoteRoute.url(lodge.code) : quoteRoute.url(), {
                onError: (refused) => {
                    refusal = refused;
                },
            })
                .then((next) => settle(next ?? null, refusal))
                .catch(() => settle(null));
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The quote follows the tour, its date and the party only.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [quoteKey, open]);

    const setChildren = (value: string) => {
        const count = Math.min(
            MAX_CHILDREN,
            Math.max(0, Number.parseInt(value, 10) || 0),
        );
        form.setData({
            ...data,
            children: value === '' ? '' : String(count),
            child_ages: Array.from(
                { length: count },
                (_, index) => data.child_ages[index] ?? '',
            ),
        });
    };

    const pickTour = (value: string) => {
        const next = tours.find((one) => String(one.id) === value);
        const session = startSession(next?.sessions ?? [], initialSession);
        form.setData({
            ...data,
            rate_plan_id: value,
            session: session ? sessionValue(session) : '',
        });
    };

    const pickLodge = (value: string) => {
        const next = lodges.find((one) => String(one.id) === value)?.tours[0];
        const session = startSession(next?.sessions ?? [], initialSession);
        form.setData({
            ...data,
            property_id: value,
            rate_plan_id: next ? String(next.id) : '',
            session: session ? sessionValue(session) : '',
        });
    };

    const submit = () => {
        const [startsAt, endsAt] = data.session.split('-');

        if (trip?.onPick && lodge && tour) {
            trip.onPick({
                fields: {
                    property_id: lodge.id,
                    rate_plan_id: data.rate_plan_id,
                    tour_date: data.tour_date,
                    starts_at: startsAt ?? '',
                    ends_at: endsAt ?? '',
                    adults: data.adults,
                    child_ages: ages,
                    override_total: data.change_price
                        ? data.override_total
                        : null,
                    override_reason: data.change_price
                        ? data.override_reason
                        : null,
                    notes: data.notes,
                },
                lodgeName: lodge.name,
                tourName: tour.name,
                total: data.change_price
                    ? data.override_total
                    : (quote?.total ?? '0'),
            });
            onOpenChange(false);

            return;
        }

        form.transform((values) => ({
            ...ownerFields(owner, values.charge_to),
            ...(trip ? { property_id: values.property_id } : {}),
            rate_plan_id: values.rate_plan_id,
            tour_date: values.tour_date,
            starts_at: startsAt ?? '',
            ends_at: endsAt ?? '',
            adults: values.adults,
            child_ages: ages,
            override_total: values.change_price ? values.override_total : null,
            override_reason: values.change_price
                ? values.override_reason
                : null,
            notes: values.notes,
        }));
        const url = trip?.reservationId
            ? storeDayTrip.url({ reservation: trip.reservationId })
            : owner.type === 'walk-in'
              ? storeWalkIn.url()
              : store.url();
        form.post(url, {
            preserveScroll: true,
            ...(trip ? { except: KEEP_OPTIONS } : {}),
            onSuccess: () => onOpenChange(false),
        });
    };

    const room = quote?.rooms[0];
    const ownerError =
        errors['guest.full_name'] ?? errors['guest.phone'] ?? errors.company_id;
    const ownerErrorRef = useRef<HTMLDivElement>(null);

    // Book tour is at the bottom of the Sheet and this error at the top.
    useEffect(() => {
        ownerErrorRef.current?.scrollIntoView({ block: 'center' });
    }, [form.errors]);

    return (
        <FormOverlay
            variant="sheet"
            size="lg"
            open={open}
            onOpenChange={onOpenChange}
            title={trip ? 'Add day trip' : 'Book tour'}
            description={
                trip
                    ? 'A day tour for guests who do not stay at the lodge that sells it. It gets its own booking and folio at that lodge, on this trip.'
                    : `A day tour for ${OWNER_WORDS[owner.type]}, priced for the party.`
            }
            errors={errors}
            dirty={form.isDirty}
            discardTitle="Discard this tour?"
            onSubmit={submit}
            submitLabel={trip ? 'Add day trip' : 'Book tour'}
            processing={form.processing}
            submitDisabled={
                data.rate_plan_id === '' ||
                data.session === '' ||
                !quotable ||
                quoting ||
                quoteRefused ||
                (isReservation && data.charge_to === '') ||
                (quote !== null && quote.total === null) ||
                (trip?.onPick !== undefined &&
                    (quote === null ||
                        (data.change_price &&
                            (data.override_total === '' ||
                                data.override_reason.trim() === ''))))
            }
        >
            {trip && trip.lodges === null && <Spinner />}
            {trip?.lodges?.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    No lodge has a tour you can book. You need access to
                    non-room reservations and facility bookings at the lodge
                    that sells it.
                </p>
            )}
            <FieldGroup
                className={trip && !lodge ? 'hidden' : 'gap-3 sm:gap-4'}
            >
                {bookingFor && (
                    <BookingForCard
                        owner={bookingFor}
                        onChange={onChangeOwner}
                    />
                )}
                {ownerError && (
                    <FieldError ref={ownerErrorRef}>{ownerError}</FieldError>
                )}
                {trip && (
                    <Field data-invalid={!!errors.property_id}>
                        <FieldLabel htmlFor="tour-lodge">Lodge</FieldLabel>
                        <SearchableSelect
                            id="tour-lodge"
                            name="property_id"
                            options={lodges.map((one) => ({
                                value: String(one.id),
                                label: one.name,
                            }))}
                            value={data.property_id}
                            onValueChange={pickLodge}
                            clearable={false}
                        />
                        <FieldError>{errors.property_id}</FieldError>
                    </Field>
                )}
                <Field data-invalid={!!errors.rate_plan_id}>
                    <div className="flex items-baseline justify-between gap-3">
                        <FieldLabel htmlFor="tour-plan">Tour</FieldLabel>
                        {tour && (
                            <span className="truncate text-sm leading-snug text-muted-foreground">
                                {tour.facilityName}, {tour.capacity} places
                            </span>
                        )}
                    </div>
                    <SearchableSelect
                        id="tour-plan"
                        name="rate_plan_id"
                        options={tours.map((one) => ({
                            value: String(one.id),
                            label: one.name,
                        }))}
                        value={data.rate_plan_id}
                        onValueChange={pickTour}
                        clearable={false}
                    />
                    {tour && tour.stays.length > 0 && (
                        <FieldDescription>
                            {`Includes ${tour.stays.join(', ')}: note the hotel's confirmation number below.`}
                        </FieldDescription>
                    )}
                    <FieldError>{errors.rate_plan_id}</FieldError>
                </Field>
                <div className="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-4">
                    <Field data-invalid={!!dateError}>
                        <FieldLabel htmlFor="tour-date">Date</FieldLabel>
                        <DatePicker
                            id="tour-date"
                            value={data.tour_date}
                            onChange={(value) =>
                                form.setData('tour_date', value)
                            }
                            min={
                                owner.type === 'event'
                                    ? owner.startsOn
                                    : undefined
                            }
                            max={
                                owner.type === 'event'
                                    ? owner.endsOn
                                    : undefined
                            }
                            aria-invalid={!!dateError}
                        />
                        <FieldError>{dateError}</FieldError>
                    </Field>
                    <Field data-invalid={!!errors.starts_at}>
                        <FieldLabel htmlFor="tour-session">Session</FieldLabel>
                        <EnumSelect
                            id="tour-session"
                            name="session"
                            options={(tour?.sessions ?? []).map((session) => ({
                                value: sessionValue(session),
                                label: `${session.startsAt}–${session.endsAt}`,
                            }))}
                            value={data.session}
                            onValueChange={(value) =>
                                form.setData('session', value)
                            }
                        />
                        <FieldError>{errors.starts_at}</FieldError>
                    </Field>
                    <Field data-invalid={!!errors.adults}>
                        <FieldLabel htmlFor="tour-adults">Adults</FieldLabel>
                        <Input
                            id="tour-adults"
                            type="number"
                            min="1"
                            max="99"
                            inputMode="numeric"
                            value={data.adults}
                            onChange={(event) =>
                                form.setData('adults', event.target.value)
                            }
                            aria-invalid={!!errors.adults}
                        />
                        <FieldError>{errors.adults}</FieldError>
                    </Field>
                    <Field data-invalid={!!errors.child_ages}>
                        <FieldLabel htmlFor="tour-children">
                            Children
                        </FieldLabel>
                        <Input
                            id="tour-children"
                            type="number"
                            min="0"
                            max={MAX_CHILDREN}
                            inputMode="numeric"
                            placeholder="e.g. 1"
                            value={data.children}
                            onChange={(event) =>
                                setChildren(event.target.value)
                            }
                            aria-invalid={!!errors.child_ages}
                        />
                    </Field>
                </div>
                {data.child_ages.length > 0 && (
                    <div className="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3">
                        {data.child_ages.map((age, index) => (
                            <Field
                                key={index}
                                data-invalid={!!errors[`child_ages.${index}`]}
                            >
                                <FieldLabel htmlFor={`tour-child-${index}`}>
                                    Child {index + 1} age
                                </FieldLabel>
                                <Input
                                    id={`tour-child-${index}`}
                                    type="number"
                                    min="0"
                                    max="17"
                                    inputMode="numeric"
                                    placeholder="e.g. 7"
                                    value={age}
                                    onChange={(event) =>
                                        form.setData(
                                            'child_ages',
                                            data.child_ages.map(
                                                (current, position) =>
                                                    position === index
                                                        ? event.target.value
                                                        : current,
                                            ),
                                        )
                                    }
                                    aria-invalid={
                                        !!errors[`child_ages.${index}`]
                                    }
                                />
                            </Field>
                        ))}
                    </div>
                )}
                {childError && <FieldError>{childError}</FieldError>}
                {isReservation && (
                    <Field data-invalid={!!errors.charge_to}>
                        <FieldLabel htmlFor="tour-charge-to">
                            Charge to
                        </FieldLabel>
                        <SearchableSelect
                            id="tour-charge-to"
                            name="charge_to"
                            options={owner.chargeToOptions}
                            value={data.charge_to}
                            onValueChange={(value) =>
                                form.setData('charge_to', value)
                            }
                            clearable={false}
                        />
                        <FieldError>{errors.charge_to}</FieldError>
                    </Field>
                )}
                {(owner.type === 'event' || owner.type === 'walk-in') && (
                    <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
                        <span className="font-medium">Charge to</span>
                        <span className="text-muted-foreground">
                            {owner.chargeTo}
                        </span>
                    </div>
                )}

                <Field>
                    <FieldLabel htmlFor="tour-notes">Notes</FieldLabel>
                    <Textarea
                        id="tour-notes"
                        rows={1}
                        className="min-h-9"
                        maxLength={2000}
                        placeholder="e.g. Vegetarian lunch for two"
                        value={data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
                <div className="divide-y rounded-lg border">
                    <div className="flex flex-col gap-2 px-4 py-2.5 sm:py-3">
                        <div className="flex items-baseline justify-between gap-3 text-sm">
                            <span className="font-medium">Price</span>
                            {room && quote?.payingPax != null && (
                                <span className="text-muted-foreground">
                                    {quote.payingPax} paying{' '}
                                    {quote.payingPax === 1 ? 'guest' : 'guests'}
                                </span>
                            )}
                        </div>
                        {agesMissing ? (
                            <p className="text-sm text-muted-foreground">
                                Enter each child's age to see the price.
                            </p>
                        ) : quoting ? (
                            <Spinner />
                        ) : room ? (
                            <dl className="flex flex-col gap-1.5 text-sm">
                                {room.parts.map((part, index) => (
                                    <div
                                        key={index}
                                        className="flex justify-between gap-3"
                                    >
                                        <dt className="text-muted-foreground">
                                            {part.quantity > 1
                                                ? `${part.label}, ${part.quantity} × ${amountText(part.unitAmount)}`
                                                : part.label}
                                        </dt>
                                        <dd className="tabular-nums">
                                            {Number(part.amount) === 0 ? (
                                                'free'
                                            ) : (
                                                <MoneyText
                                                    amount={part.amount}
                                                    currency={currency}
                                                    plain
                                                />
                                            )}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                {quoteRefused
                                    ? 'Correct the fields above to see the price.'
                                    : (quote?.error ??
                                      (quotable
                                          ? 'The price could not be loaded.'
                                          : 'Pick the tour, date and party.'))}
                            </p>
                        )}
                    </div>
                    {room && (
                        <div className="flex justify-between gap-3 px-4 py-2.5 text-sm font-medium sm:py-3">
                            <span>Total</span>
                            <MoneyText
                                amount={quote?.total ?? '0'}
                                currency={currency}
                            />
                        </div>
                    )}
                    <div className="flex flex-col gap-4 px-4 py-2.5 sm:py-3">
                        <Field orientation="horizontal">
                            <Switch
                                id="tour-change-price"
                                checked={data.change_price}
                                onCheckedChange={(checked) =>
                                    form.setData('change_price', checked)
                                }
                            />
                            <FieldLabel htmlFor="tour-change-price">
                                Change the price
                            </FieldLabel>
                        </Field>
                        {data.change_price && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field data-invalid={!!errors.override_total}>
                                    <FieldLabel htmlFor="tour-total">
                                        New total
                                    </FieldLabel>
                                    <MoneyInput
                                        id="tour-total"
                                        value={data.override_total}
                                        onChange={(value) =>
                                            form.setData(
                                                'override_total',
                                                value,
                                            )
                                        }
                                        currency={currency}
                                        invalid={!!errors.override_total}
                                    />
                                    <FieldError>
                                        {errors.override_total}
                                    </FieldError>
                                </Field>
                                <Field data-invalid={!!errors.override_reason}>
                                    <FieldLabel htmlFor="tour-reason">
                                        Reason
                                    </FieldLabel>
                                    <Input
                                        id="tour-reason"
                                        placeholder="e.g. Agreed group price"
                                        maxLength={500}
                                        value={data.override_reason}
                                        onChange={(event) =>
                                            form.setData(
                                                'override_reason',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.override_reason}
                                    />
                                    <FieldError>
                                        {errors.override_reason}
                                    </FieldError>
                                </Field>
                            </div>
                        )}
                    </div>
                </div>
            </FieldGroup>
        </FormOverlay>
    );
}

/**
 * Book tour on an event or a reservation, or for a walk-in, or Add day trip on a trip: a day package for a party on a date and session. The
 * server prices it from the package's sheet (adults, each child, the single supplement, the pax tier) and books a place
 * for every guest on the package's facility; the browser calculates nothing. See docs/09-packages/05-day-packages.md#book-a-tour.
 */
export function BookTourSheet(props: Props) {
    const opened = useFreshOnOpen(props.open);
    const loaded = props.owner.type !== 'trip' || props.owner.lodges !== null;

    // The form starts again once a trip's lodges are loaded, so it opens on the first tour.
    return <BookTourForm key={`${opened}-${loaded}`} {...props} />;
}
