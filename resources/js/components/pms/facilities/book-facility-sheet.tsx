import { useForm, useHttp } from '@inertiajs/react';
import { Building2, TriangleAlert, User } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import { CompanySelect } from '@/components/pms/company-select';
import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { facilityPickerOptions } from '@/components/pms/facility-picker-options';
import { FacilitySelect } from '@/components/pms/facility-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { GuestPicker } from '@/components/pms/guest-picker';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import { SearchableSelect } from '@/components/pms/searchable-select';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import {
    quote as quoteRoute,
    store,
    update,
    walkIn as storeWalkIn,
} from '@/routes/facility-bookings';
import { store as storeFolio } from '@/routes/facility-bookings/folios';
import { cn } from '@/lib/utils';
import { BookingForCard } from './booking-for-card';
import type { BookingFor } from './booking-for-card';

type Facility = App.Data.Facilities.FacilityOptionData;
type Booking = App.Data.Facilities.FacilityBookingRowData;
type Quote = App.Data.Facilities.FacilityBookingQuoteData;
type Guest = App.Data.Guests.GuestOptionData;
type Company = App.Data.CityLedger.CompanyOptionData;

/**
 * Who the booking belongs to. An event charges its own folio; a reservation picks one in Charge to. A walk-in has no
 * record yet: saving makes a non-room reservation in the guest's name, and the booking charges its folio.
 */
export type BookingOwner =
    | {
          type: 'walk-in';
          guestName: string;
          /** E.164 when valid, else as typed; empty when not given. */
          guestPhone: string;
      }
    | {
          type: 'event';
          id: number;
          /** The event's first and last day, `Y-m-d`. Bookings must fall inside them. */
          startsOn: string;
          endsOn: string;
          /** What Charge to shows, read only: the event folio. */
          chargeTo: string;
      }
    | {
          type: 'reservation';
          id: number;
          /** The business date when it is inside the stay, else the arrival date. Any date is allowed. */
          defaultDate: string;
          chargeToOptions: App.Data.Facilities.ChargeToOptionData[];
          /** The routed folio of each facility, by facility id. */
          defaultChargeTo: Record<string, string | null>;
          /** Shows **+ New third-party folio…** (needs `folio.transfer`). */
          canCreateFolio: boolean;
          canViewCompany: boolean;
          companies?: Company[];
      };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    owner: BookingOwner;
    facilities: Facility[];
    /** The booking to edit. Without it the Sheet books a new one. */
    booking?: Booking;
    currency: App.Data.Property.CurrencyData | null;
    /** A new booking starts on this facility (by id) and this date, as Book facility on the Timeline does. */
    initialFacilityId?: number;
    initialDate?: string;
    /** A new booking starts on this session of the initial facility, as Book on the Session Sheet does. */
    initialSession?: { startsAt: string; endsAt: string };
    /** The card that names the owner, with **Change**, which goes back to the Timeline's For step. */
    bookingFor?: BookingFor;
    onChangeOwner?: () => void;
};

type FormData = {
    facility_id: string;
    booking_date: string;
    starts_at: string;
    ends_at: string;
    /** On a Person facility, the adults; the head count is adults plus `children`. */
    quantity: string;
    children: string;
    unit_amount: string;
    notes: string;
    charge_to: string;
    /** A private booking (a charter): the whole facility at its time, at the private price. */
    private: boolean;
};

/** The Charge to choice that swaps the Sheet to the payer step. */
const NEW_FOLIO = 'new';

const sessionKey = (startsAt: string, endsAt: string) =>
    `${startsAt}-${endsAt}`;

function BookFacilityForm({
    open,
    onOpenChange,
    owner,
    facilities,
    booking,
    currency,
    initialFacilityId,
    initialDate,
    initialSession,
    bookingFor,
    onChangeOwner,
}: Props) {
    const isReservation = owner.type === 'reservation';
    const startFacility = booking
        ? undefined
        : facilities.find((one) => one.id === initialFacilityId);
    const form = useForm<FormData>({
        facility_id: booking
            ? String(booking.facilityId)
            : startFacility
              ? String(startFacility.id)
              : '',
        booking_date:
            booking?.bookingDate ??
            initialDate ??
            (owner.type === 'event'
                ? owner.startsOn
                : owner.type === 'reservation'
                  ? owner.defaultDate
                  : ''),
        starts_at:
            booking?.startsAt ??
            (startFacility ? (initialSession?.startsAt ?? '') : ''),
        ends_at:
            booking?.endsAt ??
            (startFacility ? (initialSession?.endsAt ?? '') : ''),
        quantity: booking ? String(booking.quantity - booking.children) : '1',
        children: booking ? String(booking.children) : '0',
        unit_amount: booking?.unitAmount ?? startFacility?.listPrice ?? '',
        notes: booking?.notes ?? '',
        private: booking?.private ?? false,
        charge_to:
            booking?.chargeTo ??
            (startFacility && owner.type === 'reservation'
                ? (owner.defaultChargeTo[String(startFacility.id)] ??
                  owner.chargeToOptions[0]?.value ??
                  '')
                : ''),
    });
    const { data, setData } = form;
    const [step, setStep] = useState<'booking' | 'payer'>('booking');
    const [chargeToPicked, setChargeToPicked] = useState(booking !== undefined);
    const errors = form.errors as Partial<Record<string, string>>;
    const facility = facilities.find(
        (one) => String(one.id) === data.facility_id,
    );
    const hasSessions = (facility?.sessions.length ?? 0) > 0;
    const byPerson = facility?.bookedBy === 'person';
    const children = byPerson ? Number(data.children || 0) : 0;
    /** What the server counts: the adults plus the children on a Person facility. */
    const headCount = Number(data.quantity || 0) + children;
    const listPrice = data.private
        ? (facility?.privatePrice ?? null)
        : (facility?.listPrice ?? null);
    const chargedByHand = facility !== undefined && listPrice === null;
    /** A package activity: it keeps no price, so the price field is hidden. */
    const inPackage = booking?.includedInPackage === true;

    const http = useHttp<Record<string, string | number | null>, Quote>(
        'post',
        quoteRoute.url(),
        {},
    );
    const [quote, setQuote] = useState<Quote | null>(null);

    useEffect(() => {
        if (!open || data.facility_id === '' || data.booking_date === '') {
            setQuote(null);

            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            http.transform(() => ({
                ...(owner.type === 'reservation'
                    ? { reservation_id: owner.id, charge_to: data.charge_to }
                    : owner.type === 'event'
                      ? { event_id: owner.id }
                      : { walk_in: 1 }),
                facility_id: data.facility_id,
                booking_id: booking?.id ?? null,
                booking_date: data.booking_date,
                starts_at: data.starts_at,
                ends_at: data.ends_at,
                quantity: data.quantity === '' ? 1 : headCount,
                unit_amount:
                    chargedByHand || inPackage ? null : data.unit_amount,
                private: data.private ? 1 : 0,
            }));
            http.submit()
                .then((answer) => current && setQuote(answer))
                .catch(() => current && setQuote(null));
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The quote depends only on what staff typed or picked.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [
        open,
        data.facility_id,
        data.booking_date,
        data.starts_at,
        data.ends_at,
        data.quantity,
        data.children,
        data.unit_amount,
        data.charge_to,
        data.private,
    ]);

    const facilityOptions = facilityPickerOptions(facilities);

    const sessionOptions: EnumOption[] = (facility?.sessions ?? []).map(
        (session) => {
            const places = quote?.sessions.find(
                (one) =>
                    one.startsAt === session.startsAt &&
                    one.endsAt === session.endsAt,
            );

            return {
                value: sessionKey(session.startsAt, session.endsAt),
                label:
                    places === undefined
                        ? `${session.startsAt}–${session.endsAt}`
                        : `${session.startsAt}–${session.endsAt} · ${places.left} of ${facility?.capacity} left`,
            };
        },
    );

    const pickFacility = (value: string) => {
        const picked = facilities.find((one) => String(one.id) === value);

        setData((current) => ({
            ...current,
            facility_id: value,
            starts_at: '',
            ends_at: '',
            unit_amount: picked?.listPrice ?? '',
            private: false,
            charge_to:
                owner.type === 'reservation' && !chargeToPicked
                    ? (owner.defaultChargeTo[value] ??
                      owner.chargeToOptions[0]?.value ??
                      '')
                    : current.charge_to,
        }));
    };

    const chargeToOptions: EnumOption[] =
        owner.type === 'reservation'
            ? [
                  ...owner.chargeToOptions,
                  ...(booking?.chargeTo &&
                  !owner.chargeToOptions.some(
                      (option) => option.value === booking.chargeTo,
                  )
                      ? [
                            {
                                value: booking.chargeTo,
                                label: booking.chargeToLabel ?? 'Folio',
                                disabled: true,
                            },
                        ]
                      : []),
                  ...(owner.canCreateFolio
                      ? [
                            {
                                value: NEW_FOLIO,
                                label: '+ New third-party folio…',
                            },
                        ]
                      : []),
              ]
            : [];

    const pickChargeTo = (value: string) => {
        if (value === NEW_FOLIO) {
            setStep('payer');

            return;
        }

        setChargeToPicked(true);
        setData('charge_to', value);
    };

    const payerForm = useForm<{
        payerType: string;
        payer: Guest | null;
        company: string;
    }>({ payerType: 'guest', payer: null, company: '' });
    const payerErrors = payerForm.errors as Partial<Record<string, string>>;
    const payerIsCompany = payerForm.data.payerType === 'company';

    useFormOptions(
        open &&
            step === 'payer' &&
            owner.type === 'reservation' &&
            owner.canViewCompany,
        owner.type === 'reservation' && owner.companies !== undefined,
        'companies',
    );

    const createFolio = () => {
        payerForm.transform((values) =>
            values.payerType === 'company'
                ? { payer_company_id: values.company || null }
                : { payer_guest_id: values.payer?.id ?? null },
        );
        if (owner.type !== 'reservation') {
            return;
        }

        payerForm.post(storeFolio.url({ reservation: owner.id }), {
            preserveScroll: true,
            preserveState: true,
            except: KEEP_OPTIONS,
            onSuccess: (page) => {
                const created = (
                    page.flash as { chargeToFolioCreated?: string } | undefined
                )?.chargeToFolioCreated;

                if (created) {
                    setChargeToPicked(true);
                    setData('charge_to', created);
                }

                payerForm.reset();
                setStep('booking');
            },
        });
    };

    const pickSession = (value: string) => {
        const [startsAt, endsAt] = value.split('-');

        setData((current) => ({
            ...current,
            starts_at: startsAt,
            ends_at: endsAt,
        }));
    };

    const priceChanged =
        listPrice !== null &&
        data.unit_amount !== '' &&
        Number(data.unit_amount) !== Number(listPrice);

    const togglePrivate = (checked: boolean) =>
        setData((current) => ({
            ...current,
            private: checked,
            unit_amount:
                (checked ? facility?.privatePrice : facility?.listPrice) ?? '',
        }));

    const submit = () => {
        form.transform((values) => ({
            ...(booking
                ? {}
                : {
                      ...(owner.type === 'reservation'
                          ? { reservation_id: owner.id }
                          : owner.type === 'event'
                            ? { event_id: owner.id }
                            : {
                                  guest: {
                                      full_name: owner.guestName,
                                      phone: owner.guestPhone || null,
                                  },
                              }),
                      facility_id: values.facility_id,
                  }),
            ...(isReservation ? { charge_to: values.charge_to } : {}),
            booking_date: values.booking_date,
            starts_at: values.starts_at,
            ends_at: values.ends_at,
            quantity: Number(values.quantity || 0) + children,
            children,
            unit_amount:
                chargedByHand || inPackage ? null : values.unit_amount || null,
            notes: values.notes,
            private: values.private,
        }));

        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (booking) {
            form.put(update.url({ facilityBooking: booking.id }), options);
        } else if (owner.type === 'walk-in') {
            form.post(storeWalkIn.url(), options);
        } else {
            form.post(store.url(), options);
        }
    };

    if (step === 'payer' && owner.type === 'reservation') {
        return (
            <FormOverlay
                variant="sheet"
                size="lg"
                open={open}
                onOpenChange={onOpenChange}
                title="New third-party folio"
                description="A folio with its own payer, for example a company that pays the hall. It is picked in Charge to."
                errors={payerErrors}
                dirty
                discardTitle="Discard this booking?"
                onSubmit={createFolio}
                submitLabel="Create folio"
                processing={payerForm.processing}
                footer={
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                payerForm.clearErrors();
                                setStep('booking');
                            }}
                        >
                            Back
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                payerForm.processing ||
                                (payerIsCompany
                                    ? payerForm.data.company === ''
                                    : payerForm.data.payer === null)
                            }
                            focusableWhenDisabled
                        >
                            {payerForm.processing && (
                                <Spinner data-icon="inline-start" />
                            )}
                            Create folio
                        </Button>
                    </>
                }
            >
                {owner.canViewCompany && (
                    <ChoiceCards
                        id="booking-payer-type"
                        legend="Payer"
                        choices={[
                            {
                                value: 'guest',
                                label: 'Guest',
                                description: 'A guest of the property.',
                                icon: User,
                            },
                            {
                                value: 'company',
                                label: 'Company',
                                description: 'Settled to the city ledger.',
                                icon: Building2,
                            },
                        ]}
                        value={payerForm.data.payerType}
                        onValueChange={(value) =>
                            payerForm.setData('payerType', value)
                        }
                    />
                )}
                {payerIsCompany ? (
                    <Field data-invalid={!!payerErrors.payer_company_id}>
                        <FieldLabel htmlFor="booking-payer-company">
                            Company
                        </FieldLabel>
                        <CompanySelect
                            id="booking-payer-company"
                            value={payerForm.data.company}
                            onValueChange={(value) =>
                                payerForm.setData('company', value)
                            }
                            companies={owner.companies ?? []}
                            invalid={!!payerErrors.payer_company_id}
                        />
                        <FieldError>{payerErrors.payer_company_id}</FieldError>
                    </Field>
                ) : (
                    <Field data-invalid={!!payerErrors.payer_guest_id}>
                        <FieldLabel htmlFor="booking-payer-guest">
                            Guest
                        </FieldLabel>
                        <GuestPicker
                            id="booking-payer-guest"
                            value={payerForm.data.payer}
                            onChange={(guest) =>
                                payerForm.setData('payer', guest)
                            }
                            invalid={!!payerErrors.payer_guest_id}
                        />
                        <FieldError>{payerErrors.payer_guest_id}</FieldError>
                    </Field>
                )}
            </FormOverlay>
        );
    }

    return (
        <FormOverlay
            variant="sheet"
            size="lg"
            open={open}
            onOpenChange={onOpenChange}
            title={booking ? 'Edit booking' : 'Book activity or facility'}
            description={
                booking
                    ? undefined
                    : owner.type === 'walk-in'
                      ? 'Saving makes a non-room reservation with its own folio.'
                      : `Book an activity, a hall or equipment for this ${isReservation ? 'reservation' : 'event'}.`
            }
            errors={errors}
            dirty={form.isDirty}
            discardTitle="Discard this booking?"
            onSubmit={submit}
            submitLabel={booking ? 'Save booking' : 'Book'}
            processing={form.processing}
            submitDisabled={
                data.facility_id === '' ||
                data.starts_at === '' ||
                data.ends_at === '' ||
                data.quantity === '' ||
                headCount < 1 ||
                (isReservation && data.charge_to === '') ||
                (quote?.refusal ?? null) !== null
            }
        >
            <FieldGroup className="gap-4">
                {bookingFor && (
                    <BookingForCard
                        owner={bookingFor}
                        onChange={onChangeOwner}
                    />
                )}
                <Field data-invalid={!!errors.facility_id}>
                    <FieldLabel htmlFor="booking-facility">
                        Activity or facility
                    </FieldLabel>
                    <FacilitySelect
                        id="booking-facility"
                        name="facility_id"
                        options={facilityOptions}
                        value={data.facility_id}
                        onValueChange={pickFacility}
                        disabled={booking !== undefined}
                        invalid={!!errors.facility_id}
                    />
                    <FieldError>{errors.facility_id}</FieldError>
                </Field>

                <div
                    className={cn(
                        'grid gap-x-3 gap-y-4 sm:gap-x-4',
                        // The session label carries its places left, so it gets the wider column on a phone.
                        hasSessions
                            ? 'grid-cols-[8rem_minmax(0,1fr)] sm:grid-cols-2'
                            : 'grid-cols-2 sm:grid-cols-3',
                    )}
                >
                    <Field
                        data-invalid={!!errors.booking_date}
                        className={cn(
                            !hasSessions && 'col-span-2 sm:col-span-1',
                        )}
                    >
                        <FieldLabel htmlFor="booking-date">Date</FieldLabel>
                        <DatePicker
                            id="booking-date"
                            value={data.booking_date}
                            onChange={(value) => setData('booking_date', value)}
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
                            placeholder="e.g. 12/12/2026"
                            aria-invalid={!!errors.booking_date}
                        />
                        <FieldError>{errors.booking_date}</FieldError>
                    </Field>

                    {hasSessions ? (
                        <Field data-invalid={!!errors.starts_at}>
                            <FieldLabel htmlFor="booking-session">
                                Session
                            </FieldLabel>
                            <EnumSelect
                                id="booking-session"
                                name="session"
                                options={sessionOptions}
                                value={
                                    data.starts_at === ''
                                        ? ''
                                        : sessionKey(
                                              data.starts_at,
                                              data.ends_at,
                                          )
                                }
                                onValueChange={pickSession}
                                placeholder="Choose a session"
                                aria-invalid={!!errors.starts_at}
                            />
                            <FieldError>{errors.starts_at}</FieldError>
                        </Field>
                    ) : (
                        <>
                            <Field data-invalid={!!errors.starts_at}>
                                <FieldLabel htmlFor="booking-from">
                                    From
                                </FieldLabel>
                                <Input
                                    id="booking-from"
                                    type="time"
                                    value={data.starts_at}
                                    onChange={(change) =>
                                        setData(
                                            'starts_at',
                                            change.target.value,
                                        )
                                    }
                                    aria-invalid={!!errors.starts_at}
                                />
                                <FieldError>{errors.starts_at}</FieldError>
                            </Field>
                            <Field data-invalid={!!errors.ends_at}>
                                <FieldLabel htmlFor="booking-to">To</FieldLabel>
                                <Input
                                    id="booking-to"
                                    type="time"
                                    value={data.ends_at}
                                    onChange={(change) =>
                                        setData('ends_at', change.target.value)
                                    }
                                    aria-invalid={!!errors.ends_at}
                                />
                                <FieldError>{errors.ends_at}</FieldError>
                            </Field>
                        </>
                    )}
                </div>

                <div
                    className={cn(
                        'grid grid-cols-2 gap-4',
                        byPerson && 'sm:grid-cols-3',
                    )}
                >
                    {byPerson ? (
                        <>
                            <Field data-invalid={!!errors.quantity}>
                                <FieldLabel htmlFor="booking-adults">
                                    Adults
                                </FieldLabel>
                                <Input
                                    id="booking-adults"
                                    type="number"
                                    inputMode="numeric"
                                    min={0}
                                    placeholder="e.g. 2"
                                    value={data.quantity}
                                    onChange={(change) =>
                                        setData('quantity', change.target.value)
                                    }
                                    aria-invalid={!!errors.quantity}
                                />
                                <FieldError>{errors.quantity}</FieldError>
                            </Field>
                            <Field data-invalid={!!errors.children}>
                                <div className="flex items-baseline justify-between gap-2">
                                    <FieldLabel htmlFor="booking-children">
                                        Children
                                    </FieldLabel>
                                    <span className="truncate text-sm leading-snug text-muted-foreground">
                                        {headCount === 1
                                            ? '1 person'
                                            : `${headCount} people`}
                                    </span>
                                </div>
                                <Input
                                    id="booking-children"
                                    type="number"
                                    inputMode="numeric"
                                    min={0}
                                    placeholder="0"
                                    value={data.children}
                                    onChange={(change) =>
                                        setData('children', change.target.value)
                                    }
                                    aria-invalid={!!errors.children}
                                />
                                <FieldError>{errors.children}</FieldError>
                            </Field>
                        </>
                    ) : (
                        <Field data-invalid={!!errors.quantity}>
                            <div className="flex items-baseline justify-between gap-2">
                                <FieldLabel htmlFor="booking-quantity">
                                    Quantity
                                </FieldLabel>
                                {facility && (
                                    <span className="truncate text-sm leading-snug text-muted-foreground">
                                        {facility.capacityUnitLabel}
                                    </span>
                                )}
                            </div>
                            <Input
                                id="booking-quantity"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                placeholder="e.g. 20"
                                value={data.quantity}
                                onChange={(change) =>
                                    setData('quantity', change.target.value)
                                }
                                aria-invalid={!!errors.quantity}
                            />
                            <FieldError>{errors.quantity}</FieldError>
                        </Field>
                    )}
                    {facility && !chargedByHand && !inPackage && (
                        <Field
                            data-invalid={!!errors.unit_amount}
                            className={cn(
                                byPerson && 'col-span-2 sm:col-span-1',
                            )}
                        >
                            <div className="flex items-baseline justify-between gap-2">
                                <FieldLabel htmlFor="booking-price">
                                    Price
                                </FieldLabel>
                                <span className="truncate text-sm leading-snug text-muted-foreground">
                                    {data.private
                                        ? 'Per booking'
                                        : facility.rateBasisLabel}
                                </span>
                            </div>
                            <MoneyInput
                                id="booking-price"
                                currency={currency}
                                value={data.unit_amount}
                                onChange={(value) =>
                                    setData('unit_amount', value)
                                }
                                invalid={!!errors.unit_amount}
                            />
                            {priceChanged && listPrice !== null && (
                                <FieldDescription>
                                    List price{' '}
                                    <MoneyText
                                        amount={listPrice}
                                        currency={currency}
                                        plain
                                    />
                                </FieldDescription>
                            )}
                            <FieldError>{errors.unit_amount}</FieldError>
                        </Field>
                    )}
                </div>

                {facility?.privatePrice != null && (
                    <Field
                        orientation="horizontal"
                        className="items-start"
                        data-invalid={!!errors.private}
                    >
                        <Switch
                            id="booking-private"
                            checked={data.private}
                            onCheckedChange={togglePrivate}
                            className="mt-0.5"
                        />
                        <FieldContent>
                            <FieldLabel htmlFor="booking-private">
                                Private booking
                            </FieldLabel>
                            <FieldDescription>
                                Takes the whole {facility.name} at this time, at
                                one price for the group. Nobody else can join.
                            </FieldDescription>
                            <FieldError>{errors.private}</FieldError>
                        </FieldContent>
                    </Field>
                )}

                <Field data-invalid={!!errors.charge_to}>
                    {owner.type === 'reservation' ? (
                        <>
                            <FieldLabel htmlFor="booking-charge-to">
                                Charge to
                            </FieldLabel>
                            <SearchableSelect
                                id="booking-charge-to"
                                name="charge_to"
                                options={chargeToOptions}
                                value={data.charge_to}
                                onValueChange={pickChargeTo}
                                placeholder="Choose a folio"
                                invalid={!!errors.charge_to}
                                clearable={false}
                            />
                            <FieldError>{errors.charge_to}</FieldError>
                        </>
                    ) : (
                        <>
                            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
                                <span className="font-medium">Charge to</span>
                                <span className="text-muted-foreground">
                                    {owner.type === 'event'
                                        ? owner.chargeTo
                                        : `New activity & event folio · ${owner.guestName}`}
                                </span>
                            </div>
                            <FieldError>
                                {errors['guest.full_name'] ??
                                    errors['guest.phone']}
                            </FieldError>
                        </>
                    )}
                    {inPackage ? (
                        <FieldDescription>
                            In package: no charge. The package price already
                            includes it.
                        </FieldDescription>
                    ) : (
                        chargedByHand && (
                            <FieldDescription>
                                Charged by hand: post the charge on the folio
                                yourself.
                            </FieldDescription>
                        )
                    )}
                </Field>

                <Field data-invalid={!!errors.notes}>
                    <FieldLabel htmlFor="booking-notes">Notes</FieldLabel>
                    <Textarea
                        id="booking-notes"
                        rows={1}
                        className="min-h-9"
                        maxLength={2000}
                        placeholder="e.g. Round tables, stage on the left"
                        value={data.notes}
                        onChange={(change) =>
                            setData('notes', change.target.value)
                        }
                        aria-invalid={!!errors.notes}
                    />
                    <FieldError>{errors.notes}</FieldError>
                </Field>

                {quote?.refusal && (
                    <Alert variant="destructive" aria-live="polite">
                        <TriangleAlert />
                        <AlertDescription>{quote.refusal}</AlertDescription>
                    </Alert>
                )}
                {quote?.warning && (
                    <Alert aria-live="polite">
                        <TriangleAlert />
                        <AlertDescription>{quote.warning}</AlertDescription>
                    </Alert>
                )}
                {quote?.amount && (
                    <p
                        className="text-sm text-muted-foreground"
                        aria-live="polite"
                    >
                        <MoneyText
                            amount={quote.amount}
                            currency={currency}
                            plain
                        />
                        {quote.taxes.map((tax) => (
                            <span key={tax.name}>
                                {tax.inclusive ? ' incl. ' : ' + '}
                                {tax.name}{' '}
                                <MoneyText
                                    amount={tax.amount}
                                    currency={currency}
                                    plain
                                />
                            </span>
                        ))}
                    </p>
                )}
            </FieldGroup>
        </FormOverlay>
    );
}

/**
 * Book activity or facility, and Edit booking, on an event or a reservation. A reservation picks the folio in Charge to, and
 * **+ New third-party folio…** swaps the Sheet body to a payer step that creates the folio and comes back with it
 * picked (one overlay only). The server sends the price line, the clash refusal, the Tentative hold
 * warning and the places left in each session; the browser calculates none of them.
 * See docs/33-facilities/04-facility-bookings.md#book-activity-or-facility-sheet.
 */
export function BookFacilitySheet(props: Props) {
    return <BookFacilityForm key={useFreshOnOpen(props.open)} {...props} />;
}
