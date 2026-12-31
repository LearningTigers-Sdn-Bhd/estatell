import { useForm, useHttp } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import {
    quote as quoteRoute,
    store,
    walkIn as storeWalkIn,
} from '@/routes/tours';
import { startSession } from './timeline-book-facility-step';

type Tour = App.Data.Facilities.TourOptionData;
type Quote = App.Data.Packages.PackageQuoteData;

/**
 * Who the tour is booked for: an event's folio, or a reservation's folio picked in Charge to. A walk-in has no record
 * yet: saving makes a non-room reservation in the guest's name, paid by the guest or by the company picked.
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
    | { type: 'event'; id: number; defaultDate: string; chargeTo: string }
    | {
          type: 'reservation';
          id: number;
          defaultDate: string;
          chargeToOptions: App.Data.Facilities.ChargeToOptionData[];
      };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    owner: TourOwner;
    tours: Tour[];
    currency: App.Data.Property.CurrencyData | null;
    /** The tour starts on this session when it has it, as Book on the Session Sheet does. */
    initialSession?: { startsAt: string; endsAt: string };
    /** Shows "For {ownerLabel}" with **Change**, which goes back to the Book flow's For step. */
    ownerLabel?: string;
    onChangeOwner?: () => void;
};

type FormData = {
    rate_plan_id: string;
    tour_date: string;
    session: string;
    adults: string;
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
};

/** The fields that say who the tour is for. */
const ownerFields = (owner: TourOwner, chargeTo: string) => {
    if (owner.type === 'walk-in') {
        return {
            guest: { full_name: owner.guestName, phone: owner.guestPhone },
            company_id: owner.companyId,
        };
    }

    return owner.type === 'reservation'
        ? { reservation_id: owner.id, charge_to: chargeTo }
        : { event_id: owner.id };
};

function BookTourForm({
    open,
    onOpenChange,
    owner,
    tours,
    currency,
    initialSession,
    ownerLabel,
    onChangeOwner,
}: Props) {
    const isReservation = owner.type === 'reservation';
    const first = tours[0];
    const firstSession = startSession(first?.sessions ?? [], initialSession);
    const form = useForm<FormData>({
        rate_plan_id: first ? String(first.id) : '',
        tour_date: owner.defaultDate,
        session: firstSession ? sessionValue(firstSession) : '',
        adults: '2',
        child_ages: [],
        charge_to: isReservation ? (owner.chargeToOptions[0]?.value ?? '') : '',
        change_price: false,
        override_total: '',
        override_reason: '',
        notes: '',
    });
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const tour = tours.find((one) => String(one.id) === data.rate_plan_id);
    const ages = data.child_ages.filter((age) => /^\d+$/.test(age)).map(Number);
    const http = useHttp<
        {
            rate_plan_id: string;
            tour_date: string;
            adults: string;
            child_ages: number[];
        },
        Quote
    >({ rate_plan_id: '', tour_date: '', adults: '', child_ages: [] });
    const [quote, setQuote] = useState<Quote | null>(null);
    const quoteKey = JSON.stringify([
        data.rate_plan_id,
        data.tour_date,
        data.adults,
        ages,
    ]);

    useEffect(() => {
        if (!open || data.rate_plan_id === '' || data.adults === '') {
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
            http.post(quoteRoute.url())
                .then((answer) => current && setQuote(answer))
                .catch(() => current && setQuote(null));
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The quote follows the tour, its date and the party only.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [quoteKey, open]);

    const pickTour = (value: string) => {
        const next = tours.find((one) => String(one.id) === value);
        const session = startSession(next?.sessions ?? [], initialSession);
        form.setData({
            ...data,
            rate_plan_id: value,
            session: session ? sessionValue(session) : '',
        });
    };

    const submit = () => {
        const [startsAt, endsAt] = data.session.split('-');
        form.transform((values) => ({
            ...ownerFields(owner, values.charge_to),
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
        form.post(owner.type === 'walk-in' ? storeWalkIn.url() : store.url(), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const room = quote?.rooms[0];
    const ownerError =
        errors['guest.full_name'] ?? errors['guest.phone'] ?? errors.company_id;

    return (
        <FormOverlay
            variant="sheet"
            size="lg"
            open={open}
            onOpenChange={onOpenChange}
            title="Book tour"
            description={`A day tour for ${OWNER_WORDS[owner.type]}, priced from its sheet for the party. It takes a place on the tour's boat or van for every guest.`}
            errors={errors}
            dirty={form.isDirty}
            discardTitle="Discard this tour?"
            onSubmit={submit}
            submitLabel="Book tour"
            processing={form.processing}
            submitDisabled={
                data.rate_plan_id === '' ||
                data.session === '' ||
                (isReservation && data.charge_to === '') ||
                (quote !== null && quote.total === null)
            }
        >
            <FieldGroup>
                {ownerLabel !== undefined && (
                    <Field orientation="horizontal">
                        <FieldLabel>For</FieldLabel>
                        <span className="min-w-0 flex-1 truncate text-sm">
                            {ownerLabel}
                        </span>
                        {onChangeOwner && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={onChangeOwner}
                            >
                                Change
                            </Button>
                        )}
                    </Field>
                )}
                {ownerError && <FieldError>{ownerError}</FieldError>}
                <Field data-invalid={!!errors.rate_plan_id}>
                    <FieldLabel htmlFor="tour-plan">Tour</FieldLabel>
                    <EnumSelect
                        id="tour-plan"
                        name="rate_plan_id"
                        options={tours.map((one) => ({
                            value: String(one.id),
                            label: one.name,
                        }))}
                        value={data.rate_plan_id}
                        onValueChange={pickTour}
                    />
                    {tour && (
                        <FieldDescription>
                            On {tour.facilityName}, {tour.capacity} places.
                            {tour.stays.length > 0 &&
                                ` Includes ${tour.stays.join(', ')}: note the hotel's confirmation number below.`}
                        </FieldDescription>
                    )}
                    <FieldError>{errors.rate_plan_id}</FieldError>
                </Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field data-invalid={!!errors.tour_date}>
                        <FieldLabel htmlFor="tour-date">Date</FieldLabel>
                        <DatePicker
                            id="tour-date"
                            value={data.tour_date}
                            onChange={(value) =>
                                form.setData('tour_date', value)
                            }
                        />
                        <FieldError>{errors.tour_date}</FieldError>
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
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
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
                    <Field>
                        <FieldLabel>Children's ages</FieldLabel>
                        <div className="flex flex-wrap items-center gap-2">
                            {data.child_ages.map((age, index) => (
                                <span
                                    key={index}
                                    className="flex items-center gap-1"
                                >
                                    <Input
                                        type="number"
                                        min="0"
                                        max="17"
                                        inputMode="numeric"
                                        className="w-16"
                                        aria-label={`Age of child ${index + 1}`}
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
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Remove child ${index + 1}`}
                                        onClick={() =>
                                            form.setData(
                                                'child_ages',
                                                data.child_ages.filter(
                                                    (_, position) =>
                                                        position !== index,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </span>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    form.setData('child_ages', [
                                        ...data.child_ages,
                                        '',
                                    ])
                                }
                            >
                                <Plus data-icon="inline-start" />
                                Child
                            </Button>
                        </div>
                    </Field>
                </div>
                {isReservation && (
                    <Field data-invalid={!!errors.charge_to}>
                        <FieldLabel htmlFor="tour-charge-to">
                            Charge to
                        </FieldLabel>
                        <EnumSelect
                            id="tour-charge-to"
                            name="charge_to"
                            options={owner.chargeToOptions}
                            value={data.charge_to}
                            onValueChange={(value) =>
                                form.setData('charge_to', value)
                            }
                        />
                        <FieldError>{errors.charge_to}</FieldError>
                    </Field>
                )}
                {!isReservation && (
                    <Field>
                        <FieldLabel>Charge to</FieldLabel>
                        <span className="text-sm">{owner.chargeTo}</span>
                    </Field>
                )}

                <div className="flex flex-col gap-2 rounded-lg border p-3">
                    <span className="text-sm font-medium">Price</span>
                    {http.processing ? (
                        <Spinner />
                    ) : room ? (
                        <dl className="flex flex-col gap-1 text-sm">
                            {room.parts.map((part, index) => (
                                <div
                                    key={index}
                                    className="flex justify-between gap-3"
                                >
                                    <dt className="text-muted-foreground">
                                        {part.quantity > 1
                                            ? `${part.label} · ${part.quantity} × ${amountText(part.unitAmount)}`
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
                            {quote?.payingPax !== null &&
                                quote?.payingPax !== undefined && (
                                    <p className="text-xs text-muted-foreground">
                                        {quote.payingPax} paying{' '}
                                        {quote.payingPax === 1
                                            ? 'guest'
                                            : 'guests'}
                                    </p>
                                )}
                            <Separator />
                            <div className="flex justify-between gap-3 font-medium">
                                <dt>Total</dt>
                                <dd>
                                    <MoneyText
                                        amount={quote?.total ?? '0'}
                                        currency={currency}
                                    />
                                </dd>
                            </div>
                        </dl>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {quote?.error ?? 'Pick the tour and the party.'}
                        </p>
                    )}
                </div>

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
                                    form.setData('override_total', value)
                                }
                                currency={currency}
                                invalid={!!errors.override_total}
                            />
                            <FieldError>{errors.override_total}</FieldError>
                        </Field>
                        <Field data-invalid={!!errors.override_reason}>
                            <FieldLabel htmlFor="tour-reason">
                                Reason
                            </FieldLabel>
                            <Input
                                id="tour-reason"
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
                            <FieldError>{errors.override_reason}</FieldError>
                        </Field>
                    </div>
                )}
                <Field>
                    <FieldLabel htmlFor="tour-notes">Notes</FieldLabel>
                    <Textarea
                        id="tour-notes"
                        maxLength={2000}
                        value={data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
            </FieldGroup>
        </FormOverlay>
    );
}

/**
 * Book tour on an event or a reservation, or for a walk-in: a day package for a party on a date and session. The server prices it from
 * the package's sheet (adults, each child, the single supplement, the pax tier) and books a place for every guest on
 * the package's facility; the browser calculates nothing. See docs/09-packages/05-day-packages.md#book-a-tour.
 */
export function BookTourSheet(props: Props) {
    return <BookTourForm key={useFreshOnOpen(props.open)} {...props} />;
}
