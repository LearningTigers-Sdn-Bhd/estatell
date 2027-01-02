import { Link, useHttp } from '@inertiajs/react';
import {
    BedDouble,
    CalendarDays,
    Compass,
    Footprints,
    Ticket,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import { CompanySelect } from '@/components/pms/company-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { OptionalBadge } from '@/components/pms/optional-badge';
import { PhoneInput } from '@/components/pms/phone-input';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { buttonVariants } from '@/components/ui/button';
import {
    Combobox,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
} from '@/components/ui/combobox';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { create as newEvent } from '@/routes/events';
import {
    event as ownerEvent,
    events as ownerEvents,
    reservation as ownerReservation,
    reservations as ownerReservations,
    walkIn as ownerWalkIn,
} from '@/routes/facility-bookings/owners';
import { BookFacilitySheet } from './book-facility-sheet';
import type { BookingOwner } from './book-facility-sheet';
import type { BookingFor } from './booking-for-card';
import { BookTourSheet } from './book-tour-sheet';
import type { TourOwner } from './book-tour-sheet';
import {
    forStepReady,
    offersTours,
    toursOn,
} from './timeline-book-facility-step';
import type { BookingKind, OwnerType } from './timeline-book-facility-step';

type Reservation = App.Data.Facilities.FacilityOwnerReservationData;
type OwnerEvent = App.Data.Facilities.FacilityOwnerEventData;
type Facility = App.Data.Facilities.FacilityOptionData;
type Tour = App.Data.Facilities.TourOptionData;

/** What the reservation's Facilities tab sends for the Sheet, read here when a reservation is picked. */
type ReservationSheet = {
    facilities: Facility[];
    tours: Tour[];
    chargeToOptions: App.Data.Facilities.ChargeToOptionData[];
    defaultChargeTo: Record<string, string | null>;
    facilityDefaultDate: string;
};

type EventsAnswer = { events: OwnerEvent[]; facilities: Facility[] };

type WalkInAnswer = {
    facilities: Facility[];
    tours: Tour[];
    companies: App.Data.CityLedger.CompanyOptionData[];
};

/**
 * The facility and date the Timeline's day peek (or the Session Sheet, with its session) asked to book. The Activity
 * Calendar's **+ Book** sends no facility: staff pick it in the Book Sheet.
 */
export type TimelineBookingCell = {
    facilityId: number | null;
    facilityName: string | null;
    date: string;
    session?: { startsAt: string; endsAt: string };
};

type Picked =
    | {
          kind: 'activity';
          owner: BookingOwner;
          bookingFor: BookingFor;
          facilities: Facility[];
      }
    | { kind: 'tour'; owner: TourOwner; bookingFor: BookingFor; tours: Tour[] }
    | null;

const SEARCH_MIN_LENGTH = 2;

function dayLabel(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/**
 * Live reservations that match the text, asked for after a pause in typing. A slow answer to an older text never
 * replaces a newer one. Nothing is asked for under two characters.
 */
function useReservationSearch(text: string): {
    results: Reservation[];
    searching: boolean;
} {
    const [results, setResults] = useState<Reservation[]>([]);
    const [searching, setSearching] = useState(false);
    const latest = useRef(0);
    const query = text.trim();

    useEffect(() => {
        const request = ++latest.current;

        if (query.length < SEARCH_MIN_LENGTH) {
            setResults([]);
            setSearching(false);

            return;
        }

        setSearching(true);

        const timeout = setTimeout(async () => {
            try {
                const response = await fetch(
                    ownerReservations.url({}, { query: { q: query } }),
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    },
                );
                const body = (await response.json()) as Reservation[];

                if (request === latest.current) {
                    setResults(body);
                }
            } catch {
                if (request === latest.current) {
                    setResults([]);
                }
            } finally {
                if (request === latest.current) {
                    setSearching(false);
                }
            }
        }, 300);

        return () => clearTimeout(timeout);
    }, [query]);

    return { results, searching };
}

function ReservationSearch({
    value,
    onChange,
}: {
    value: Reservation | null;
    onChange: (reservation: Reservation | null) => void;
}) {
    const [query, setQuery] = useState('');
    const { results, searching } = useReservationSearch(query);
    const items =
        value && !results.some((one) => one.id === value.id)
            ? [...results, value]
            : results;

    return (
        <Combobox
            items={items}
            value={value}
            onValueChange={(next) => onChange(next as Reservation | null)}
            onInputValueChange={(next, details) => {
                if (details.reason !== 'item-press') {
                    setQuery(next);
                }
            }}
            itemToStringLabel={(one: Reservation) => one.label}
            isItemEqualToValue={(item: Reservation, selected: Reservation) =>
                item.id === selected.id
            }
            filter={null}
        >
            <ComboboxInput
                id="book-for-reservation"
                className="w-full"
                placeholder="Search guest, reference or room"
                autoComplete="off"
                showClear
            />
            <ComboboxContent>
                <ComboboxEmpty>
                    {searching
                        ? 'Searching…'
                        : query.trim().length < SEARCH_MIN_LENGTH
                          ? 'Type at least 2 letters to search.'
                          : 'No live reservations found.'}
                </ComboboxEmpty>
                <ComboboxList>
                    {(one: Reservation) => (
                        <ComboboxItem key={one.id} value={one}>
                            <span className="flex min-w-0 flex-1 flex-col">
                                <span className="truncate">{one.label}</span>
                                <span className="truncate text-xs text-muted-foreground">
                                    {one.detail}
                                </span>
                            </span>
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}

/**
 * Book facility from the Timeline's day peek or the Activity Calendar. **What to book** (one activity or facility, or a
 * day tour) shows when a tour runs on the facility, or on any facility when none is picked. The For step picks a live reservation (searched),
 * an event on the date (listed), or a walk-in (a name and phone; the Book Sheet's save makes the non-room reservation);
 * **+ New event** opens the New event page with the date and facility filled in. Next opens the
 * Book facility Sheet with the facility, date and owner filled in (Book tour for a day tour, with the
 * tours open to the payer), and its **Change** comes back here. The Sheet
 * saves through `facility-bookings.store`, which checks again. A new third-party folio is not offered here: staff
 * make it on the reservation's Facilities tab. See docs/33-facilities/05-timeline-and-report.md.
 */
export function TimelineBookFacility({
    cell,
    onClose,
    canViewReservations,
    canViewEvents,
    canManageEvents,
    canBookWalkIn,
    tourFacilityIds,
    currency,
}: {
    cell: TimelineBookingCell | null;
    onClose: () => void;
    canViewReservations: boolean;
    canViewEvents: boolean;
    canManageEvents: boolean;
    /** `events.manage` and `guests.manage`: a walk-in booking makes a non-room reservation and a guest. */
    canBookWalkIn: boolean;
    /** The facilities a day tour runs on. */
    tourFacilityIds: number[];
    currency: App.Data.Property.CurrencyData | null;
}) {
    const [type, setType] = useState<OwnerType>(
        canViewReservations
            ? 'reservation'
            : canViewEvents
              ? 'event'
              : 'walk-in',
    );
    const [kind, setKind] = useState<BookingKind>('activity');
    const [companyId, setCompanyId] = useState('');
    const [walkInOptions, setWalkInOptions] = useState<WalkInAnswer | null>(
        null,
    );
    const [noTours, setNoTours] = useState(false);
    const noToursRef = useRef<HTMLDivElement>(null);
    const [walkInName, setWalkInName] = useState('');
    const [walkInPhone, setWalkInPhone] = useState('');
    const [reservation, setReservation] = useState<Reservation | null>(null);
    const [eventId, setEventId] = useState('');
    const [events, setEvents] = useState<EventsAnswer | null>(null);
    const [picked, setPicked] = useState<Picked>(null);
    const [failed, setFailed] = useState(false);
    const sheetHttp = useHttp<Record<string, never>, ReservationSheet>(
        'get',
        '',
        {},
    );
    const eventsHttp = useHttp<Record<string, never>, EventsAnswer>(
        'get',
        '',
        {},
    );
    const walkInHttp = useHttp<Record<string, never>, WalkInAnswer>(
        'get',
        '',
        {},
    );
    const eventToursHttp = useHttp<Record<string, never>, { tours: Tour[] }>(
        'get',
        '',
        {},
    );
    const isTour = kind === 'tour';

    // A new cell starts the For step again.
    useEffect(() => {
        setKind('activity');
        setCompanyId('');
        setReservation(null);
        setEventId('');
        setWalkInName('');
        setWalkInPhone('');
        setEvents(null);
        setPicked(null);
        setFailed(false);
    }, [cell?.facilityId, cell?.date]);

    // "No day tour" is about the payer picked, so another pick clears it.
    useEffect(() => {
        setNoTours(false);
    }, [cell, kind, type, reservation, eventId, companyId]);

    // On a phone the message can be below the fold.
    useEffect(() => {
        if (noTours) {
            noToursRef.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [noTours]);

    // The companies that can pay load when a walk-in's day tour is chosen.
    useEffect(() => {
        if (
            cell === null ||
            !isTour ||
            type !== 'walk-in' ||
            walkInOptions !== null
        ) {
            return;
        }

        let current = true;

        walkInHttp
            .get(ownerWalkIn.url())
            .then((answer) => current && setWalkInOptions(answer))
            .catch(() => current && setFailed(true));

        return () => {
            current = false;
        };
        // The list depends only on the choices.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cell === null, isTour, type, walkInOptions]);

    // The events on the date load when the Event choice shows.
    useEffect(() => {
        if (cell === null || type !== 'event' || events !== null) {
            return;
        }

        let current = true;

        eventsHttp
            .get(ownerEvents.url({}, { query: { date: cell.date } }))
            .then((answer) => current && setEvents(answer))
            .catch(() => current && setFailed(true));

        return () => {
            current = false;
        };
        // The list depends only on the date and the choice.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cell?.date, type, events]);

    if (cell === null) {
        return null;
    }

    const chosenEvent = events?.events.find(
        (one) => String(one.id) === eventId,
    );

    const company = walkInOptions?.companies.find(
        (one) => String(one.id) === companyId,
    );

    /** Open Book tour with the payer's tours, or say there is none. */
    const pickTour = (
        owner: TourOwner,
        bookingFor: BookingFor,
        offered: Tour[],
    ) => {
        const tours = toursOn(offered, cell.facilityId);

        if (tours.length === 0) {
            setNoTours(true);

            return;
        }

        setPicked({ kind: 'tour', owner, bookingFor, tours });
    };

    const next = () => {
        setFailed(false);
        setNoTours(false);

        if (type === 'walk-in' && walkInName.trim() !== '') {
            const guestName = walkInName.trim();
            const walkIn = {
                icon: Footprints,
                name: guestName,
                detail: 'Walk-in',
            };

            if (isTour) {
                walkInHttp
                    .get(
                        ownerWalkIn.url(
                            {},
                            company
                                ? { query: { company_id: company.id } }
                                : undefined,
                        ),
                    )
                    .then((answer) =>
                        pickTour(
                            {
                                type: 'walk-in',
                                guestName,
                                guestPhone: walkInPhone,
                                companyId: company?.id ?? null,
                                defaultDate: cell.date,
                                chargeTo: `New activity & event folio · ${company?.name ?? guestName}`,
                            },
                            {
                                ...walkIn,
                                detail: company
                                    ? `Walk-in, paid by ${company.name}`
                                    : walkIn.detail,
                            },
                            answer.tours,
                        ),
                    )
                    .catch(() => setFailed(true));

                return;
            }

            walkInHttp
                .get(ownerWalkIn.url())
                .then((answer) =>
                    setPicked({
                        kind: 'activity',
                        owner: {
                            type: 'walk-in',
                            guestName,
                            guestPhone: walkInPhone,
                        },
                        bookingFor: walkIn,
                        facilities: answer.facilities,
                    }),
                )
                .catch(() => setFailed(true));

            return;
        }

        if (type === 'event' && chosenEvent && events) {
            const chargeTo = `Activity & event folio · ${chosenEvent.payerName}`;
            const bookingFor = {
                icon: CalendarDays,
                name: chosenEvent.name,
                detail: `Event ${chosenEvent.number}, paid by ${chosenEvent.payerName}`,
            };

            if (isTour) {
                eventToursHttp
                    .get(ownerEvent.url({ event: chosenEvent.id }))
                    .then((answer) =>
                        pickTour(
                            {
                                type: 'event',
                                id: chosenEvent.id,
                                defaultDate: cell.date,
                                startsOn: chosenEvent.startsOn,
                                endsOn: chosenEvent.endsOn,
                                chargeTo,
                            },
                            bookingFor,
                            answer.tours,
                        ),
                    )
                    .catch(() => setFailed(true));

                return;
            }

            setPicked({
                kind: 'activity',
                owner: {
                    type: 'event',
                    id: chosenEvent.id,
                    startsOn: chosenEvent.startsOn,
                    endsOn: chosenEvent.endsOn,
                    chargeTo,
                },
                bookingFor,
                facilities: events.facilities,
            });

            return;
        }

        if (type === 'reservation' && reservation) {
            const bookingFor = {
                icon: BedDouble,
                name: reservation.label,
                detail: reservation.detail,
            };

            sheetHttp
                .get(ownerReservation.url({ reservation: reservation.id }))
                .then((sheet) => {
                    if (isTour) {
                        pickTour(
                            {
                                type: 'reservation',
                                id: reservation.id,
                                defaultDate: cell.date,
                                chargeToOptions: sheet.chargeToOptions,
                            },
                            bookingFor,
                            sheet.tours,
                        );

                        return;
                    }

                    setPicked({
                        kind: 'activity',
                        owner: {
                            type: 'reservation',
                            id: reservation.id,
                            defaultDate: sheet.facilityDefaultDate,
                            chargeToOptions: sheet.chargeToOptions,
                            defaultChargeTo: sheet.defaultChargeTo,
                            canCreateFolio: false,
                            canViewCompany: false,
                        },
                        bookingFor,
                        facilities: sheet.facilities,
                    });
                })
                .catch(() => setFailed(true));
        }
    };

    if (picked?.kind === 'tour') {
        return (
            <BookTourSheet
                open
                onOpenChange={(open) => !open && onClose()}
                owner={picked.owner}
                tours={picked.tours}
                currency={currency}
                initialSession={cell.session}
                bookingFor={picked.bookingFor}
                onChangeOwner={() => setPicked(null)}
            />
        );
    }

    if (picked !== null) {
        return (
            <BookFacilitySheet
                open
                onOpenChange={(open) => !open && onClose()}
                owner={picked.owner}
                facilities={picked.facilities}
                currency={currency}
                initialFacilityId={cell.facilityId ?? undefined}
                initialDate={cell.date}
                initialSession={cell.session}
                bookingFor={picked.bookingFor}
                onChangeOwner={() => setPicked(null)}
            />
        );
    }

    const choices = [
        ...(canViewReservations
            ? [
                  {
                      value: 'reservation',
                      label: 'Reservation',
                      description: 'A staying guest.',
                      icon: BedDouble,
                  },
              ]
            : []),
        ...(canViewEvents
            ? [
                  {
                      value: 'event',
                      label: 'Event',
                      description: 'A group or function.',
                      icon: CalendarDays,
                  },
              ]
            : []),
        ...(canBookWalkIn
            ? [
                  {
                      value: 'walk-in',
                      label: 'Walk-in',
                      description: 'Not staying here.',
                      icon: Footprints,
                  },
              ]
            : []),
    ];

    const noToursError = noTours && (
        <FieldError ref={noToursRef}>
            No day tour is open to{' '}
            {type === 'walk-in' && company ? company.name : 'this payer'}.
        </FieldError>
    );

    return (
        <FormOverlay
            variant="sheet"
            size="lg"
            open
            onOpenChange={(open) => !open && onClose()}
            title={
                cell.facilityName !== null
                    ? `Book ${cell.facilityName}`
                    : isTour
                      ? 'Book day tour'
                      : 'Book activity'
            }
            description={`${dayLabel(cell.date)}. Who is the booking for?`}
            errors={{}}
            onSubmit={next}
            submitLabel="Next"
            processing={
                sheetHttp.processing ||
                walkInHttp.processing ||
                eventToursHttp.processing
            }
            submitDisabled={
                !forStepReady(
                    type,
                    reservation?.id ?? null,
                    eventId,
                    walkInName,
                )
            }
        >
            {offersTours(tourFacilityIds, cell.facilityId) && (
                <ChoiceCards
                    id="book-kind"
                    legend="What to book"
                    choices={[
                        {
                            value: 'activity',
                            label: 'One activity',
                            description: 'Priced per person or item.',
                            icon: Ticket,
                        },
                        {
                            value: 'tour',
                            label: 'Day tour',
                            description: 'A package priced for the party.',
                            icon: Compass,
                        },
                    ]}
                    value={kind}
                    onValueChange={(value) => setKind(value as BookingKind)}
                />
            )}
            {choices.length > 1 && (
                <ChoiceCards
                    id="book-for-type"
                    legend="For"
                    columns={choices.length === 3 ? 3 : 2}
                    choices={choices}
                    value={type}
                    onValueChange={(value) => setType(value as OwnerType)}
                />
            )}
            {type === 'walk-in' ? (
                <>
                    <Field data-invalid={failed}>
                        <FieldLabel htmlFor="book-walk-in-name">
                            Guest name
                        </FieldLabel>
                        <Input
                            id="book-walk-in-name"
                            value={walkInName}
                            maxLength={150}
                            placeholder="e.g. Tan Mei Ling"
                            autoComplete="off"
                            onChange={(change) =>
                                setWalkInName(change.target.value)
                            }
                        />
                        <FieldDescription>
                            Saving the booking makes a non-room reservation in
                            this name, with its own folio for the charge.
                        </FieldDescription>
                        {failed && (
                            <FieldError>
                                Could not load the activities. Try again.
                            </FieldError>
                        )}
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="book-walk-in-phone">
                            Phone
                        </FieldLabel>
                        <PhoneInput
                            id="book-walk-in-phone"
                            value={walkInPhone}
                            onChange={setWalkInPhone}
                        />
                    </Field>
                    {isTour && (walkInOptions?.companies.length ?? 0) > 0 && (
                        <Field data-invalid={noTours}>
                            <FieldLabel htmlFor="book-walk-in-company">
                                Company or agent <OptionalBadge />
                            </FieldLabel>
                            <CompanySelect
                                id="book-walk-in-company"
                                value={companyId}
                                onValueChange={setCompanyId}
                                companies={walkInOptions?.companies ?? []}
                                invalid={noTours}
                            />
                            <FieldDescription>
                                {company
                                    ? "Pays for the tour. The guest's phone goes in the reservation's notes."
                                    : 'Leave empty when the guest pays.'}
                            </FieldDescription>
                        </Field>
                    )}
                    {noToursError}
                </>
            ) : type === 'reservation' ? (
                <Field data-invalid={failed}>
                    <FieldLabel htmlFor="book-for-reservation">
                        Reservation
                    </FieldLabel>
                    <ReservationSearch
                        value={reservation}
                        onChange={setReservation}
                    />
                    {failed && (
                        <FieldError>
                            Could not load this reservation. Try again.
                        </FieldError>
                    )}
                    {noToursError}
                </Field>
            ) : (
                <Field data-invalid={failed}>
                    <FieldLabel htmlFor="book-for-event">Event</FieldLabel>
                    {events !== null && events.events.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No events on this date.
                        </p>
                    ) : (
                        <SearchableSelect
                            id="book-for-event"
                            name="event_id"
                            className="w-full"
                            options={(events?.events ?? []).map((one) => ({
                                value: String(one.id),
                                label: one.name,
                                description: `${one.number} · ${one.payerName}`,
                            }))}
                            value={eventId}
                            onValueChange={setEventId}
                            placeholder={
                                events === null
                                    ? 'Loading events…'
                                    : 'Choose an event'
                            }
                            disabled={events === null}
                            clearable={false}
                        />
                    )}
                    {failed && (
                        <FieldError>
                            Could not load the events. Close and try again.
                        </FieldError>
                    )}
                    {noToursError}
                    {canManageEvents && (
                        <Link
                            href={newEvent.url(
                                {},
                                {
                                    query: {
                                        date: cell.date,
                                        ...(cell.facilityId === null
                                            ? {}
                                            : { facility: cell.facilityId }),
                                    },
                                },
                            )}
                            className={buttonVariants({
                                variant: 'outline',
                                size: 'sm',
                                className: 'self-start',
                            })}
                        >
                            + New event
                        </Link>
                    )}
                </Field>
            )}
        </FormOverlay>
    );
}
