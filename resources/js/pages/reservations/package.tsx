import { EmailSuggestionHint } from '@/components/pms/email-suggestion-hint';
import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import { PackagePlus, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BookTourSheet } from '@/components/pms/facilities/book-tour-sheet';
import type { DayTripPick } from '@/components/pms/facilities/book-tour-sheet';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { addDays } from '@/components/pms/reservations/booking-lines';
import { CreditOverrideField } from '@/components/pms/city-ledger/credit-override-field';
import { CompanySelect } from '@/components/pms/company-select';
import { CountrySelect } from '@/components/pms/country-select';
import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { SearchableSelect } from '@/components/pms/searchable-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormActions } from '@/components/pms/form-actions';
import { FormSection } from '@/components/pms/form-section';
import { announceFormError, FormError } from '@/components/pms/form-error';
import { GuestPicker } from '@/components/pms/guest-picker';
import { DuplicateWarning } from '@/components/pms/guests/duplicate-warning';
import { GuestBlacklistAlerts } from '@/components/pms/guests/guest-blacklist-alerts';
import { GuestSaveNote } from '@/components/pms/guests/guest-save-note';
import {
    pickedCriteria,
    pickedFrom,
} from '@/components/pms/reservations/booking-guests';
import { MoneyInput } from '@/components/pms/money-input';
import { PageHeader } from '@/components/pms/page-header';
import { PackageActivitiesSection } from '@/components/pms/reservations/package-activities-section';
import {
    activitiesPayload,
    activityRows,
} from '@/components/pms/reservations/package-activities';
import type { ActivityChoice } from '@/components/pms/reservations/package-activities';
import {
    dateNotes,
    hasChangedPrice,
    packageTripRows,
    nightsBetween,
    packageStart,
    paidStay,
    sortByArrival,
    stayRoomTypes,
    stayRow,
    tripDates,
    withChainedDates,
    withStayPlan,
} from '@/components/pms/reservations/package-booking';
import type { PackageLegRow } from '@/components/pms/reservations/package-booking';
import { StayRow } from '@/components/pms/reservations/trip-stay-row';
import {
    useNightAvailability,
    useStayQuotes,
} from '@/components/pms/reservations/use-trip-stays';
import {
    planOpenToCompany,
    resizeAges,
} from '@/components/pms/reservations/booking-lines';
import {
    companyDefaultLabel,
    showsCollectedTaxes,
} from '@/components/pms/reservations/collected-taxes-hint';
import { eachPaysHint } from '@/components/pms/reservations/each-pays-hint';
import { RecordSelectField } from '@/components/pms/reservations/record-select-field';
import { PackageSummaryRail } from '@/components/pms/reservations/package-summary-rail';
import { RemarksFields } from '@/components/pms/reservations/remarks-fields';
import type { RemarksValue } from '@/components/pms/reservations/remarks-fields';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { index } from '@/routes/reservations';
import { create, quote, store } from '@/routes/reservations/package';

type PackageOption = App.Data.Packages.PackageBookingOptionData;
type Guest = App.Data.Guests.GuestOptionData;

type Lodge = App.Data.Packages.TripLodgeOptionData;

type Props = {
    packages: PackageOption[];
    /** This lodge first, then the group lodges the user can book. */
    lodges: Lodge[];
    /** The lodges with a day tour the user can book; empty hides Day trips. */
    dayTripLodges: App.Data.Packages.DayTripLodgeData[];
    activities: App.Data.Reservations.PackageActivityOptionData[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    today: string;
    /** Where the back arrow and Cancel go: the page that opened the form, from `back` in the query. */
    back: App.Data.Reservations.BookingBackData;
    countries: EnumOption[];
    defaultNationalityCode: string;
    remarkKinds: EnumOption[];
    currency: App.Data.Property.CurrencyData | null;
    companies: App.Data.CityLedger.CompanyOptionData[];
    canOverrideCredit: boolean;
    billingModes: EnumOption[];
    collectedTaxesPayers: EnumOption[];
    /** The names of the property's taxes with Collect at check-in on. */
    collectedTaxNames: string[];
    salesPeople: App.Data.Reservations.SalesPersonOptionData[];
    /** The active segments; empty hides the field. */
    marketSegments: App.Data.Reservations.MarketSegmentData[];
};

type QuoteAnswer = App.Data.Packages.PackageQuoteData;
/** One room of the package: its party and, per stay (by position), a room type other than the stay's ("" or absent: the stay's). */
type RoomParty = {
    adults: string;
    child_ages: string[];
    room_types: Record<string, string>;
};
type QuoteRoom = { adults: string; child_ages: number[]; room_type_id: string };
type QuoteBody = {
    rate_plan_id: string;
    start_date: string;
    room_type_id: string;
    rooms: QuoteRoom[];
};
/** A stay at an estatell lodge, for the room type pickers of each room. */
/** Whether a lodge's room type is sold by the bed. */
function isBedType(lodge: Lodge, roomTypeId: string): boolean {
    return lodge.roomTypes.some(
        (roomType) => String(roomType.id) === roomTypeId && roomType.isBed,
    );
}

type RoomLodge = { position: number; name: string; options: EnumOption[] };

const newRoom = (): RoomParty => ({
    adults: '2',
    child_ages: [],
    room_types: {},
});

/** The rooms as the quote reads them for the selling stay: child ages as numbers (an age not typed yet is left out) and each room's own room type. */
function roomsBody(rooms: RoomParty[], sellerIndex: number): QuoteRoom[] {
    return rooms.map((room) => ({
        adults: room.adults,
        child_ages: room.child_ages
            .filter((age) => /^\d+$/.test(age))
            .map(Number),
        room_type_id: room.room_types[String(sellerIndex)] ?? '',
    }));
}

/** The adults, children and children's ages of one room of the package. */
function RoomPartyField({
    position,
    room,
    errors,
    canRemove,
    lodges,
    onChange,
    onRemove,
}: {
    position: number;
    room: RoomParty;
    errors: Record<string, string | undefined>;
    canRemove: boolean;
    /** The stays whose room type this room may change; empty hides the pickers. */
    lodges: RoomLodge[];
    onChange: (room: RoomParty) => void;
    onRemove: () => void;
}) {
    const agesError = Object.entries(errors).find(([key]) =>
        key.startsWith(`rooms.${position}.child_ages`),
    )?.[1];
    const adultsError = errors[`rooms.${position}.adults`];
    const childrenError = errors[`rooms.${position}.children`];

    return (
        <fieldset className="flex flex-col gap-2 rounded-lg border p-3">
            <legend className="px-1 text-sm font-medium">
                Room {position + 1}
            </legend>
            <div className="flex items-end gap-2">
                <Field data-invalid={adultsError !== undefined}>
                    <FieldLabel htmlFor={`package-room-${position}`}>
                        Adults
                    </FieldLabel>
                    <Input
                        id={`package-room-${position}`}
                        type="number"
                        min="1"
                        max="20"
                        inputMode="numeric"
                        className="w-24"
                        value={room.adults}
                        onChange={(event) =>
                            onChange({ ...room, adults: event.target.value })
                        }
                        aria-invalid={adultsError !== undefined}
                    />
                </Field>
                <Field data-invalid={childrenError !== undefined}>
                    <FieldLabel htmlFor={`package-room-${position}-children`}>
                        Children
                    </FieldLabel>
                    <Input
                        id={`package-room-${position}-children`}
                        type="number"
                        min="0"
                        max="10"
                        inputMode="numeric"
                        className="w-24"
                        value={room.child_ages.length}
                        onChange={(event) =>
                            onChange({
                                ...room,
                                child_ages: resizeAges(
                                    room.child_ages,
                                    Math.min(
                                        10,
                                        Number.parseInt(
                                            event.target.value,
                                            10,
                                        ) || 0,
                                    ),
                                ),
                            })
                        }
                        aria-invalid={childrenError !== undefined}
                    />
                </Field>
                {canRemove && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Remove room ${position + 1}`}
                        onClick={onRemove}
                    >
                        <Trash2 />
                    </Button>
                )}
            </div>
            <FieldError>{adultsError}</FieldError>
            <FieldError>{childrenError}</FieldError>
            {lodges.map((lodge) => (
                <Field
                    key={lodge.position}
                    data-invalid={
                        !!errors[
                            `rooms.${position}.room_types.${lodge.position}`
                        ]
                    }
                >
                    <FieldLabel
                        htmlFor={`package-room-${position}-type-${lodge.position}`}
                    >
                        Room type at {lodge.name}
                    </FieldLabel>
                    <SearchableSelect
                        id={`package-room-${position}-type-${lodge.position}`}
                        className="w-56"
                        options={lodge.options}
                        placeholder="As in the itinerary"
                        value={room.room_types[String(lodge.position)] ?? ''}
                        onValueChange={(value) =>
                            onChange({
                                ...room,
                                room_types: {
                                    ...room.room_types,
                                    [String(lodge.position)]: value,
                                },
                            })
                        }
                    />
                    <FieldError>
                        {
                            errors[
                                `rooms.${position}.room_types.${lodge.position}`
                            ]
                        }
                    </FieldError>
                </Field>
            ))}
            {room.child_ages.length > 0 && (
                <Field data-invalid={agesError !== undefined}>
                    <FieldLabel>Children's ages</FieldLabel>
                    <div className="flex flex-wrap gap-2">
                        {room.child_ages.map((age, child) => (
                            <Input
                                key={child}
                                type="number"
                                min="0"
                                max="17"
                                inputMode="numeric"
                                className="w-20"
                                placeholder="Age"
                                aria-label={`Room ${position + 1}, age of child ${child + 1}`}
                                value={age}
                                onChange={(event) =>
                                    onChange({
                                        ...room,
                                        child_ages: room.child_ages.map(
                                            (current, index) =>
                                                index === child
                                                    ? event.target.value
                                                    : current,
                                        ),
                                    })
                                }
                                aria-invalid={agesError !== undefined}
                            />
                        ))}
                    </div>
                    <FieldError>{agesError}</FieldError>
                </Field>
            )}
        </fieldset>
    );
}

/** One day trip picked for the trip: the tour, its lodge, date and session, the party and the price. */
function DayTripRow({
    value,
    currency,
    error,
    onRemove,
}: {
    value: DayTripPick;
    currency: App.Data.Property.CurrencyData | null;
    error?: string;
    onRemove: () => void;
}) {
    const children = value.fields.child_ages.length;

    return (
        <li className="flex items-center justify-between gap-3 p-3 text-sm">
            <div className="flex min-w-0 flex-col gap-0.5">
                <span className="font-medium">{value.tourName}</span>
                <span className="flex flex-wrap gap-x-1.5 text-muted-foreground">
                    <span>{value.lodgeName} ·</span>
                    <DateText date={value.fields.tour_date} />
                    <span className="tabular-nums">
                        {value.fields.starts_at}–{value.fields.ends_at}
                    </span>
                    <span>
                        · {value.fields.adults}{' '}
                        {value.fields.adults === '1' ? 'adult' : 'adults'}
                        {children > 0 &&
                            `, ${children} ${children === 1 ? 'child' : 'children'}`}
                    </span>
                </span>
                <FieldError>{error}</FieldError>
            </div>
            <div className="flex items-center gap-2">
                <MoneyText amount={value.total} currency={currency} />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Remove ${value.tourName}`}
                    onClick={onRemove}
                >
                    <Trash2 />
                </Button>
            </div>
        </li>
    );
}

/**
 * New trip: stays at this lodge, other lodges of the group and third-party hotels, booked in one save. Each paid stay
 * picks its lodge, rate plan (a room rate or a package) and room type, and is priced at its own lodge. A trip can start
 * from a package's itinerary, where the package's lodge holds the package price and partner lodges book at 0.00. Dates
 * either chain from the first day, or, with Custom dates, each stay picks its own in one calendar that strikes through
 * sold-out nights. The server checks every rule on save.
 */
export default function PackageBooking({
    packages,
    lodges,
    dayTripLodges,
    activities: activityOptions,
    sources,
    today,
    back,
    countries,
    defaultNationalityCode,
    remarkKinds,
    currency,
    companies,
    canOverrideCredit,
    billingModes,
    collectedTaxesPayers,
    collectedTaxNames,
    salesPeople,
    marketSegments,
}: Props) {
    const thisLodge = lodges.find((lodge) => lodge.isThis) ?? lodges[0];
    // Only this lodge's own package is picked to start with: another lodge's package needs a stay here added first.
    const first = packages.find(
        (option) =>
            option.lodgeId === thisLodge?.id &&
            planOpenToCompany(option.access, ''),
    );
    const [guest, setGuest] = useState<Guest | null>(null);
    const [changePrice, setChangePrice] = useState(false);
    const [choices, setChoices] = useState<Record<string, ActivityChoice>>({});
    const [customDates, setCustomDates] = useState(false);
    const [addingDayTrip, setAddingDayTrip] = useState(false);
    const form = useForm({
        rate_plan_id: first ? String(first.id) : '',
        booking_source_id: sources[0] ? String(sources[0].id) : '',
        external_reference: '',
        start_date: today,
        legs: first
            ? packageTripRows(first, thisLodge, today)
            : thisLodge
              ? [stayRow(thisLodge, today)]
              : ([] as PackageLegRow[]),
        rooms: [newRoom()] as RoomParty[],
        day_trips: [] as DayTripPick[],
        booker: {
            full_name: '',
            phone: '',
            email: '',
            nationality_code: defaultNationalityCode,
        },
        override_total: '',
        override_reason: '',
        company_id: '',
        credit_override_reason: '',
        billing_mode: billingModes[0]?.value ?? 'master_pays',
        collected_taxes_payer: '',
        sales_person_id: '' as string | null,
        market_segment_id: '' as string | null,
        remarks: {} as RemarksValue,
        notes: '',
    });
    const { data, errors } = form;
    const allErrors = errors as Record<string, string | undefined>;
    const dates = tripDates(data.legs, data.start_date, customDates);
    const notes = customDates ? dateNotes(dates) : [];
    const lodgeOf = (leg: PackageLegRow) =>
        lodges.find((lodge) => String(lodge.id) === leg.property_id);
    const availability = useNightAvailability();
    const roomsNeeded = data.rooms.length;
    const stayQuotes = useStayQuotes(
        data.legs.flatMap((leg, position) =>
            leg.kind === 'stay' && lodgeOf(leg)
                ? [
                      {
                          key: String(position),
                          code: (lodgeOf(leg) as Lodge).code,
                          ratePlanId: leg.rate_plan_id,
                          roomTypeId: leg.room_type_id,
                          arrival: dates[position].arrival,
                          departure: dates[position].departure,
                          rooms: data.rooms.map((room) => ({
                              adults: Number.parseInt(room.adults, 10) || 1,
                              childAges: room.child_ages
                                  .filter((age) => /^\d+$/.test(age))
                                  .map(Number),
                              roomTypeId:
                                  room.room_types[String(position)] ?? '',
                              isBed: isBedType(
                                  lodgeOf(leg) as Lodge,
                                  room.room_types[String(position)] ||
                                      leg.room_type_id,
                              ),
                          })),
                      },
                  ]
                : [],
        ),
    );

    useEffect(() => {
        data.legs.forEach((leg, position) => {
            const lodge = lodgeOf(leg);

            if (lodge && dates[position].arrival) {
                availability.ensure(lodge.code, dates[position].arrival);
                availability.ensure(lodge.code, dates[position].departure);
            }
        });
        // Load the months each stay shows once its lodge or dates change.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [
        JSON.stringify(dates),
        JSON.stringify(data.legs.map((leg) => leg.property_id)),
    ]);
    const sellerIndex = data.legs.findIndex((leg) => leg.is_seller);
    const seller = sellerIndex === -1 ? null : data.legs[sellerIndex];
    const sellerDates = sellerIndex === -1 ? null : dates[sellerIndex];
    const adults = data.rooms.reduce(
        (sum, room) => sum + (Number.parseInt(room.adults, 10) || 0),
        0,
    );
    const activities = sellerDates
        ? activityRows(
              activityOptions,
              [{ rate_plan_id: data.rate_plan_id }],
              sellerDates.arrival,
              sellerDates.departure,
              adults,
              choices,
          )
        : [];
    const packageOption = packages.find(
        (option) => String(option.id) === data.rate_plan_id,
    );
    const packageLeg = (leg: PackageLegRow) =>
        packageOption?.legs[leg.package_leg ?? -1];
    const roomLodges: RoomLodge[] = data.legs.flatMap((leg, position) =>
        leg.property_id
            ? [
                  {
                      position,
                      name: leg.name,
                      options:
                          leg.kind === 'stay'
                              ? stayRoomTypes(lodgeOf(leg), leg.rate_plan_id)
                              : (packageLeg(leg)?.roomTypes ?? []),
                  },
              ]
            : [],
    );
    // A package limited to some companies is offered once one of them is picked, as on the booking form.
    // The tours open to the picked company, or to a guest with none.
    const openDayTripLodges = dayTripLodges
        .map((lodge) => ({
            ...lodge,
            tours: lodge.tours.filter(
                (tour) =>
                    tour.companyIds === null ||
                    tour.companyIds.includes(Number(data.company_id)),
            ),
        }))
        .filter((lodge) => lodge.tours.length > 0);
    const openPackages = packages.filter((option) =>
        planOpenToCompany(option.access, data.company_id),
    );
    const sourceType = sources.find(
        (source) => String(source.id) === data.booking_source_id,
    )?.type;
    const selectedCompany = companies.find(
        (company) => String(company.id) === data.company_id,
    );
    const showsTaxPayer = showsCollectedTaxes(
        selectedCompany?.name,
        collectedTaxNames,
        data.billing_mode,
    );

    const http = useHttp<QuoteBody, QuoteAnswer>({
        rate_plan_id: '',
        start_date: '',
        room_type_id: '',
        rooms: [],
    });
    const [answer, setAnswer] = useState<QuoteAnswer | null>(null);
    const packageFirstDay = packageStart(data.legs, dates);
    const quoteKey = JSON.stringify([
        data.rate_plan_id,
        packageOption?.lodgeCode,
        packageFirstDay,
        seller?.room_type_id,
        roomsBody(data.rooms, sellerIndex),
    ]);

    useEffect(() => {
        if (
            !seller?.room_type_id ||
            data.rate_plan_id === '' ||
            packageFirstDay === ''
        ) {
            return;
        }

        http.transform(() => ({
            rate_plan_id: data.rate_plan_id,
            start_date: packageFirstDay,
            room_type_id: seller.room_type_id,
            rooms: roomsBody(data.rooms, sellerIndex),
        }));
        // The package is priced by the lodge that sells it, which may be another lodge of the trip.
        http.post(
            packageOption ? quote.url(packageOption.lodgeCode) : quote.url(),
        )
            .then((value) => setAnswer(value))
            .catch(() => setAnswer(null));
        // The quote follows the package, its first day and this lodge's rooms only.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [quoteKey]);

    const pickPackage = (value: string) => {
        const option = packages.find((item) => String(item.id) === value);
        form.setData((current) => ({
            ...current,
            rate_plan_id: value,
            legs: option
                ? packageTripRows(option, thisLodge, current.start_date)
                : thisLodge
                  ? [stayRow(thisLodge, current.start_date)]
                  : [],
            rooms: current.rooms.map((room) => ({ ...room, room_types: {} })),
        }));
        setChoices({});
    };

    const setLeg = (position: number, values: Partial<PackageLegRow>) =>
        form.setData(
            'legs',
            data.legs.map((leg, index) =>
                index === position ? { ...leg, ...values } : leg,
            ),
        );

    /** A paid stay's lodge changed: keep its plan, room type and nights valid for the new lodge. */
    const setStay = (position: number, values: Partial<PackageLegRow>) => {
        const row = data.legs[position];

        setLeg(
            position,
            paidStay(
                row,
                values,
                lodges.find(
                    (lodge) =>
                        String(lodge.id) ===
                        (values.property_id ?? row.property_id),
                ),
                data.company_id,
                dates[position].arrival,
            ),
        );
    };

    const setPlan = (position: number, planId: string) => {
        const next = withStayPlan(
            data.legs,
            position,
            planId,
            packageOption,
            lodges,
            data.company_id,
            dates,
        );

        form.setData((current) => ({
            ...current,
            legs: next.rows,
            ...(next.endsPackage ? { rate_plan_id: '' } : {}),
        }));

        if (next.endsPackage) {
            setChoices({});
            setChangePrice(false);
        }
    };

    const addStay = () => {
        const last = dates.at(-1);
        const arrival = last?.departure || data.start_date;

        if (!thisLodge) {
            return;
        }

        form.setData('legs', [...data.legs, stayRow(thisLodge, arrival)]);
    };

    /** Custom dates: set a stay's dates, then keep the rows (and each room's room type per stay) in arrival order. */
    const setStayDates = (
        position: number,
        arrival: string,
        departure: string,
    ) => {
        const rows = data.legs.map((leg, index) => ({
            leg: index === position ? { ...leg, arrival, departure } : leg,
            from: index,
        }));
        const sorted = [...rows].sort((a, b) =>
            (a.leg.arrival || '9999').localeCompare(b.leg.arrival || '9999'),
        );

        form.setData((current) => ({
            ...current,
            legs: sorted.map((row) => row.leg),
            rooms: current.rooms.map((room) => ({
                ...room,
                room_types: Object.fromEntries(
                    sorted.flatMap((row, index) =>
                        room.room_types[String(row.from)] !== undefined
                            ? [
                                  [
                                      String(index),
                                      room.room_types[String(row.from)],
                                  ],
                              ]
                            : [],
                    ),
                ),
            })),
        }));
    };

    const removeStay = (position: number) =>
        form.setData(
            'legs',
            data.legs.filter((_, index) => index !== position),
        );

    const switchCustomDates = (on: boolean) => {
        if (on) {
            form.setData('legs', withChainedDates(data.legs, data.start_date));
        } else {
            const first = sortByArrival(data.legs);
            form.setData((current) => ({
                ...current,
                start_date: first[0]?.arrival || current.start_date,
                legs: first.map((leg) => ({
                    ...leg,
                    nights: String(
                        Math.max(1, nightsBetween(leg.arrival, leg.departure)),
                    ),
                })),
            }));
        }

        setCustomDates(on);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((values) => ({
            rate_plan_id: values.rate_plan_id || null,
            booking_source_id: values.booking_source_id,
            external_reference: values.external_reference,
            guest_id: guest?.id ?? null,
            booker: guest ? {} : values.booker,
            rooms: values.rooms.map((room) => ({
                adults: room.adults,
                child_ages: room.child_ages,
                room_types: Object.fromEntries(
                    Object.entries(room.room_types).filter(
                        ([, value]) => value !== '',
                    ),
                ),
            })),
            legs: values.legs.map((leg, position) => ({
                property_id: leg.property_id || null,
                arrival_date: dates[position].arrival,
                departure_date: dates[position].departure,
                room_type_id: leg.property_id ? leg.room_type_id : null,
                rate_plan_id: leg.kind === 'stay' ? leg.rate_plan_id : null,
                hotel_name: leg.property_id ? null : leg.hotel_name,
                confirmation_number: leg.confirmation_number || null,
                override_total: hasChangedPrice(leg)
                    ? leg.override_total
                    : null,
                override_reason: hasChangedPrice(leg)
                    ? leg.override_reason
                    : null,
            })),
            day_trips: values.day_trips.map((dayTrip) => dayTrip.fields),
            activities: activitiesPayload(activities),
            override_total: changePrice ? values.override_total : null,
            override_reason: changePrice ? values.override_reason : null,
            company_id: values.company_id || null,
            credit_override_reason: values.credit_override_reason || null,
            billing_mode: values.billing_mode,
            collected_taxes_payer: values.collected_taxes_payer || null,
            sales_person_id: values.sales_person_id || null,
            market_segment_id: values.market_segment_id || null,
            remarks: values.remarks,
            notes: values.notes,
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onError: (submitted) => {
                if (announceFormError(submitted)) {
                    return;
                }

                // The error shows on its stay or field, often far above the Book button: bring the first one into view
                // once Inertia has put the scroll back (a smooth scroll would be cut short by it).
                window.setTimeout(
                    () =>
                        document
                            .querySelector('[data-slot="field-error"]')
                            ?.scrollIntoView({ block: 'center' }),
                    50,
                );
            },
        });
    };

    // The day after the trip starts, or its first day when the first stay is one night.
    const firstStay = dates[0];
    const dayAfter = firstStay?.arrival ? addDays(firstStay.arrival, 1) : '';
    const firstTourDate =
        dayAfter !== '' && dayAfter < firstStay.departure
            ? dayAfter
            : firstStay?.arrival || data.start_date;

    const submitButton = (className?: string) => (
        <Button
            type="submit"
            className={className}
            disabled={form.processing}
            focusableWhenDisabled
        >
            {form.processing ? (
                <Spinner data-icon="inline-start" />
            ) : (
                <PackagePlus data-icon="inline-start" />
            )}
            Book trip
        </Button>
    );

    return (
        <>
            <Head title="New trip" />
            <BookTourSheet
                open={addingDayTrip}
                onOpenChange={setAddingDayTrip}
                owner={{
                    type: 'trip',
                    lodges: openDayTripLodges,
                    defaultDate: firstTourDate,
                    adults: Math.max(1, adults),
                    childAges: data.rooms.flatMap((room) =>
                        room.child_ages
                            .filter((age) => /^\d+$/.test(age))
                            .map(Number),
                    ),
                    onPick: (dayTrip) =>
                        form.setData((current) => ({
                            ...current,
                            day_trips: [...current.day_trips, dayTrip],
                        })),
                }}
                currency={currency}
            />
            <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
                <div
                    scroll-region=""
                    className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 pb-12"
                >
                    <PageHeader
                        title="New trip"
                        description="Stays at one or more lodges in one booking. Each stay is priced on its own lodge's rate plan, or start from a package."
                        back={{ href: back.href, label: back.label }}
                    />
                    <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                        <div className="flex flex-col gap-8">
                            <FormError errors={allErrors} />

                            <FormSection
                                title="Trip"
                                description="Start from a package, or build the stays below. Where the booking came from."
                            >
                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <Field data-invalid={!!errors.rate_plan_id}>
                                        <FieldLabel htmlFor="package-plan">
                                            Start from
                                        </FieldLabel>
                                        <SearchableSelect
                                            id="package-plan"
                                            name="rate_plan_id"
                                            options={[
                                                {
                                                    value: '',
                                                    label: 'No package',
                                                },
                                                ...openPackages.map(
                                                    (option) => ({
                                                        value: String(
                                                            option.id,
                                                        ),
                                                        label:
                                                            option.lodgeId ===
                                                            thisLodge?.id
                                                                ? option.name
                                                                : `${option.name} (${option.lodgeName})`,
                                                    }),
                                                ),
                                            ]}
                                            value={data.rate_plan_id}
                                            onValueChange={pickPackage}
                                        />
                                        {packageOption && (
                                            <FieldDescription>
                                                Priced as{' '}
                                                {packageOption.fixedNights}{' '}
                                                {packageOption.fixedNights === 1
                                                    ? 'night'
                                                    : 'nights'}
                                                .
                                            </FieldDescription>
                                        )}
                                        <FieldError>
                                            {errors.rate_plan_id}
                                        </FieldError>
                                    </Field>
                                    <Field hidden={customDates}>
                                        <FieldLabel htmlFor="package-start">
                                            First day
                                        </FieldLabel>
                                        <DatePicker
                                            id="package-start"
                                            value={data.start_date}
                                            min={today}
                                            onChange={(value) =>
                                                form.setData(
                                                    'start_date',
                                                    value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        data-invalid={
                                            !!errors.booking_source_id
                                        }
                                    >
                                        <FieldLabel htmlFor="package-source">
                                            Source
                                        </FieldLabel>
                                        <SearchableSelect
                                            id="package-source"
                                            name="booking_source_id"
                                            options={sources.map((source) => ({
                                                value: String(source.id),
                                                label: source.name,
                                            }))}
                                            value={data.booking_source_id}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'booking_source_id',
                                                    value,
                                                )
                                            }
                                            clearable={false}
                                        />
                                        <FieldError>
                                            {errors.booking_source_id}
                                        </FieldError>
                                    </Field>
                                    <Field>
                                        <FieldLabel htmlFor="package-reference">
                                            Ext. ref
                                        </FieldLabel>
                                        <Input
                                            id="package-reference"
                                            maxLength={100}
                                            value={data.external_reference}
                                            onChange={(event) =>
                                                form.setData(
                                                    'external_reference',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        {sourceType === 'ota' && (
                                            <FieldDescription>
                                                Add the OTA booking number if
                                                you have it.
                                            </FieldDescription>
                                        )}
                                    </Field>
                                </div>
                            </FormSection>

                            {(companies.length > 0 ||
                                salesPeople.length > 0 ||
                                marketSegments.length > 0) && (
                                <FormSection
                                    title="Agent and billing"
                                    description="For a travel agent's booking. The agent pays the whole trip on one invoice."
                                >
                                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                        {companies.length > 0 && (
                                            <Field
                                                data-invalid={
                                                    !!errors.company_id
                                                }
                                            >
                                                <FieldLabel htmlFor="package-company">
                                                    Company
                                                    {sourceType === 'company' &&
                                                        ' (required)'}
                                                </FieldLabel>
                                                <CompanySelect
                                                    id="package-company"
                                                    value={data.company_id}
                                                    onValueChange={(value) => {
                                                        // A trip with no package keeps its stays.
                                                        const stillOpen =
                                                            data.rate_plan_id ===
                                                                '' ||
                                                            packages.some(
                                                                (option) =>
                                                                    String(
                                                                        option.id,
                                                                    ) ===
                                                                        data.rate_plan_id &&
                                                                    planOpenToCompany(
                                                                        option.access,
                                                                        value,
                                                                    ),
                                                            );
                                                        form.setData(
                                                            (current) => ({
                                                                ...current,
                                                                company_id:
                                                                    value,
                                                                collected_taxes_payer:
                                                                    '',
                                                            }),
                                                        );

                                                        if (!stillOpen) {
                                                            const next =
                                                                packages.find(
                                                                    (option) =>
                                                                        planOpenToCompany(
                                                                            option.access,
                                                                            value,
                                                                        ),
                                                                );
                                                            pickPackage(
                                                                next
                                                                    ? String(
                                                                          next.id,
                                                                      )
                                                                    : '',
                                                            );
                                                        }
                                                    }}
                                                    companies={companies}
                                                    invalid={
                                                        !!errors.company_id
                                                    }
                                                />
                                                <FieldDescription>
                                                    Bills the package to the
                                                    agent. Partner lodges stay
                                                    at 0.00.
                                                </FieldDescription>
                                                <FieldError>
                                                    {errors.company_id}
                                                </FieldError>
                                                <CreditOverrideField
                                                    id="package-credit_override_reason"
                                                    error={
                                                        errors.credit_override_reason
                                                    }
                                                    canOverride={
                                                        canOverrideCredit
                                                    }
                                                    value={
                                                        data.credit_override_reason
                                                    }
                                                    onChange={(value) =>
                                                        form.setData(
                                                            'credit_override_reason',
                                                            value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        )}
                                        {data.rooms.length > 1 && (
                                            <Field>
                                                <FieldLabel htmlFor="package-billing">
                                                    Billing
                                                </FieldLabel>
                                                <EnumSelect
                                                    id="package-billing"
                                                    options={billingModes}
                                                    value={data.billing_mode}
                                                    onValueChange={(value) =>
                                                        form.setData(
                                                            'billing_mode',
                                                            value,
                                                        )
                                                    }
                                                />
                                                {eachPaysHint(
                                                    selectedCompany?.name ??
                                                        null,
                                                    data.billing_mode,
                                                ) && (
                                                    <FieldDescription>
                                                        {eachPaysHint(
                                                            selectedCompany?.name ??
                                                                null,
                                                            data.billing_mode,
                                                        )}
                                                    </FieldDescription>
                                                )}
                                            </Field>
                                        )}
                                        {showsTaxPayer && (
                                            <Field>
                                                <FieldLabel htmlFor="package-tax-payer">
                                                    {collectedTaxNames.length ===
                                                    1
                                                        ? collectedTaxNames[0]
                                                        : 'Taxes at check-in'}
                                                </FieldLabel>
                                                <EnumSelect
                                                    id="package-tax-payer"
                                                    options={
                                                        collectedTaxesPayers
                                                    }
                                                    allLabel={companyDefaultLabel(
                                                        collectedTaxesPayers,
                                                        selectedCompany?.paysCollectedTaxes ??
                                                            false,
                                                    )}
                                                    value={
                                                        data.collected_taxes_payer
                                                    }
                                                    onValueChange={(value) =>
                                                        form.setData(
                                                            'collected_taxes_payer',
                                                            value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        )}
                                        <RecordSelectField
                                            id="package-sales_person_id"
                                            label="Sales person"
                                            value={data.sales_person_id ?? ''}
                                            onValueChange={(value) =>
                                                form.setData(
                                                    'sales_person_id',
                                                    value,
                                                )
                                            }
                                            records={salesPeople}
                                            error={errors.sales_person_id}
                                        />
                                        {marketSegments.length > 0 && (
                                            <RecordSelectField
                                                id="package-market_segment_id"
                                                label="Market segment"
                                                value={
                                                    data.market_segment_id ?? ''
                                                }
                                                onValueChange={(value) =>
                                                    form.setData(
                                                        'market_segment_id',
                                                        value,
                                                    )
                                                }
                                                records={marketSegments}
                                                error={errors.market_segment_id}
                                            />
                                        )}
                                    </div>
                                </FormSection>
                            )}

                            <FormSection
                                title="Itinerary"
                                description={
                                    customDates
                                        ? 'Each stay has its own dates. Sold-out nights are struck through. A gap between stays is allowed; overlapping stays are not.'
                                        : 'Each stay starts the day the one before it ends. Each stay can take its own rate plan: a partner lodge of a package is 0.00 while it is included in the package. A third-party hotel is an itinerary row only.'
                                }
                            >
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <Field
                                        orientation="horizontal"
                                        className="w-auto"
                                    >
                                        <Switch
                                            id="trip-custom-dates"
                                            checked={customDates}
                                            onCheckedChange={switchCustomDates}
                                        />
                                        <FieldLabel htmlFor="trip-custom-dates">
                                            Custom dates
                                        </FieldLabel>
                                    </Field>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={addStay}
                                    >
                                        <Plus data-icon="inline-start" />
                                        Add stay
                                    </Button>
                                </div>
                                <div className="overflow-auto rounded-lg border">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Stay</TableHead>
                                                <TableHead>Dates</TableHead>
                                                <TableHead>Rate plan</TableHead>
                                                <TableHead>
                                                    Room type or hotel
                                                </TableHead>
                                                <TableHead>
                                                    <span className="sr-only">
                                                        Actions
                                                    </span>
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {data.legs.map((leg, position) => (
                                                <StayRow
                                                    key={position}
                                                    leg={leg}
                                                    position={position}
                                                    dates={dates[position]}
                                                    note={notes[position]}
                                                    otherName={(index) =>
                                                        data.legs[index]
                                                            ?.name ?? ''
                                                    }
                                                    customDates={customDates}
                                                    today={today}
                                                    lodges={lodges}
                                                    companyId={data.company_id}
                                                    packageRoomTypes={
                                                        packageLeg(leg)
                                                            ?.roomTypes ?? []
                                                    }
                                                    packageName={
                                                        packageOption &&
                                                        String(
                                                            packageLeg(leg)
                                                                ?.propertyId,
                                                        ) === leg.property_id
                                                            ? packageOption.name
                                                            : null
                                                    }
                                                    error={
                                                        allErrors[
                                                            `legs.${position}`
                                                        ]
                                                    }
                                                    priceErrors={{
                                                        total: allErrors[
                                                            `legs.${position}.override_total`
                                                        ],
                                                        reason: allErrors[
                                                            `legs.${position}.override_reason`
                                                        ],
                                                    }}
                                                    quote={
                                                        stayQuotes[
                                                            String(position)
                                                        ]
                                                    }
                                                    currency={currency}
                                                    roomsNeeded={roomsNeeded}
                                                    availability={availability}
                                                    canRemove={
                                                        (leg.kind === 'stay' ||
                                                            !packageOption) &&
                                                        data.legs.length > 1
                                                    }
                                                    onChange={(values) =>
                                                        setLeg(position, values)
                                                    }
                                                    onStayChange={(values) =>
                                                        setStay(
                                                            position,
                                                            values,
                                                        )
                                                    }
                                                    onPlan={(planId) =>
                                                        setPlan(
                                                            position,
                                                            planId,
                                                        )
                                                    }
                                                    onDates={(
                                                        arrival,
                                                        departure,
                                                    ) =>
                                                        setStayDates(
                                                            position,
                                                            arrival,
                                                            departure,
                                                        )
                                                    }
                                                    onRemove={() =>
                                                        removeStay(position)
                                                    }
                                                />
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            </FormSection>

                            {(openDayTripLodges.length > 0 ||
                                data.day_trips.length > 0) && (
                                <FormSection
                                    title="Day trips"
                                    description="Day tours at a lodge where the guests do not stay. Each gets its own booking and folio at that lodge, on the trip's total."
                                >
                                    <div className="flex justify-end">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setAddingDayTrip(true)
                                            }
                                        >
                                            <Plus data-icon="inline-start" />
                                            Add day trip
                                        </Button>
                                    </div>
                                    {data.day_trips.length > 0 && (
                                        <ul className="flex flex-col divide-y rounded-lg border">
                                            {data.day_trips.map(
                                                (dayTrip, position) => (
                                                    <DayTripRow
                                                        key={position}
                                                        value={dayTrip}
                                                        currency={currency}
                                                        error={
                                                            Object.entries(
                                                                allErrors,
                                                            ).find(
                                                                ([key]) =>
                                                                    key ===
                                                                        `day_trips.${position}` ||
                                                                    key.startsWith(
                                                                        `day_trips.${position}.`,
                                                                    ),
                                                            )?.[1]
                                                        }
                                                        onRemove={() =>
                                                            form.setData(
                                                                'day_trips',
                                                                data.day_trips.filter(
                                                                    (
                                                                        _,
                                                                        index,
                                                                    ) =>
                                                                        index !==
                                                                        position,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                ),
                                            )}
                                        </ul>
                                    )}
                                </FormSection>
                            )}

                            <FormSection title="Rooms">
                                <p className="text-sm text-muted-foreground">
                                    The same rooms at every lodge, each with its
                                    adults and children. With more than one
                                    room, each room can take its own room type
                                    at a lodge; the pax tier counts every room.
                                    In a dorm each guest, child or adult, takes
                                    a bed.
                                </p>
                                <div className="flex flex-wrap items-start gap-3">
                                    {data.rooms.map((room, position) => (
                                        <RoomPartyField
                                            key={position}
                                            position={position}
                                            room={room}
                                            errors={allErrors}
                                            canRemove={data.rooms.length > 1}
                                            lodges={
                                                data.rooms.length > 1
                                                    ? roomLodges
                                                    : []
                                            }
                                            onChange={(next) =>
                                                form.setData(
                                                    'rooms',
                                                    data.rooms.map(
                                                        (item, index) =>
                                                            index === position
                                                                ? next
                                                                : item,
                                                    ),
                                                )
                                            }
                                            onRemove={() =>
                                                form.setData(
                                                    'rooms',
                                                    data.rooms.filter(
                                                        (_, index) =>
                                                            index !== position,
                                                    ),
                                                )
                                            }
                                        />
                                    ))}
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            form.setData('rooms', [
                                                ...data.rooms,
                                                newRoom(),
                                            ])
                                        }
                                    >
                                        <Plus data-icon="inline-start" />
                                        Add room
                                    </Button>
                                </div>
                            </FormSection>

                            <FormSection title="Booker">
                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <Field className="sm:col-span-2 lg:col-span-4">
                                        <FieldLabel htmlFor="package-guest">
                                            Existing guest
                                        </FieldLabel>
                                        <GuestPicker
                                            id="package-guest"
                                            value={guest}
                                            onChange={setGuest}
                                            invalid={!!allErrors.guest_id}
                                            includeGroup
                                        />
                                        <FieldError>
                                            {allErrors.guest_id}
                                        </FieldError>
                                        <FieldDescription>
                                            Or leave it empty and enter a new
                                            guest below. Each partner lodge gets
                                            its own copy of the guest.
                                        </FieldDescription>
                                    </Field>
                                    {guest !== null && (
                                        <div className="flex flex-col gap-4 empty:hidden sm:col-span-2 lg:col-span-4">
                                            <GuestBlacklistAlerts
                                                guest={guest}
                                            />
                                            {pickedFrom(guest) !== null && (
                                                <>
                                                    <DuplicateWarning
                                                        picked
                                                        criteria={pickedCriteria(
                                                            guest,
                                                        )}
                                                        onUse={(match) =>
                                                            setGuest({
                                                                ...match,
                                                                phoneLabel:
                                                                    match.phone,
                                                                propertyName:
                                                                    null,
                                                            })
                                                        }
                                                    />
                                                    <GuestSaveNote
                                                        guest={guest}
                                                        typedName={
                                                            guest.fullName
                                                        }
                                                        adding
                                                        edited={false}
                                                    />
                                                </>
                                            )}
                                        </div>
                                    )}
                                    {guest === null && (
                                        <>
                                            <Field
                                                data-invalid={
                                                    !!allErrors[
                                                        'booker.full_name'
                                                    ]
                                                }
                                            >
                                                <FieldLabel htmlFor="package-name">
                                                    Full name
                                                </FieldLabel>
                                                <Input
                                                    id="package-name"
                                                    maxLength={150}
                                                    value={
                                                        data.booker.full_name
                                                    }
                                                    onChange={(event) =>
                                                        form.setData('booker', {
                                                            ...data.booker,
                                                            full_name:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                                <FieldError>
                                                    {
                                                        allErrors[
                                                            'booker.full_name'
                                                        ]
                                                    }
                                                </FieldError>
                                            </Field>
                                            <Field
                                                data-invalid={
                                                    !!allErrors['booker.phone']
                                                }
                                            >
                                                <FieldLabel htmlFor="package-phone">
                                                    Phone
                                                </FieldLabel>
                                                <Input
                                                    id="package-phone"
                                                    type="tel"
                                                    value={data.booker.phone}
                                                    onChange={(event) =>
                                                        form.setData('booker', {
                                                            ...data.booker,
                                                            phone: event.target
                                                                .value,
                                                        })
                                                    }
                                                />
                                                <FieldError>
                                                    {allErrors['booker.phone']}
                                                </FieldError>
                                            </Field>
                                            <Field
                                                data-invalid={
                                                    !!allErrors['booker.email']
                                                }
                                            >
                                                <FieldLabel htmlFor="package-email">
                                                    Email
                                                </FieldLabel>
                                                <Input
                                                    id="package-email"
                                                    type="email"
                                                    value={data.booker.email}
                                                    onChange={(event) =>
                                                        form.setData('booker', {
                                                            ...data.booker,
                                                            email: event.target
                                                                .value,
                                                        })
                                                    }
                                                />
                                                <EmailSuggestionHint
                                                    email={data.booker.email}
                                                    onUse={(email) =>
                                                        form.setData('booker', {
                                                            ...data.booker,
                                                            email,
                                                        })
                                                    }
                                                />
                                                <FieldError>
                                                    {allErrors['booker.email']}
                                                </FieldError>
                                            </Field>
                                            <Field>
                                                <FieldLabel htmlFor="package-nationality">
                                                    Nationality
                                                </FieldLabel>
                                                <CountrySelect
                                                    id="package-nationality"
                                                    options={countries}
                                                    value={
                                                        data.booker
                                                            .nationality_code
                                                    }
                                                    onValueChange={(value) =>
                                                        form.setData('booker', {
                                                            ...data.booker,
                                                            nationality_code:
                                                                value,
                                                        })
                                                    }
                                                />
                                            </Field>
                                        </>
                                    )}
                                </div>
                            </FormSection>

                            {activities.length > 0 && sellerDates && (
                                <FormSection
                                    title={`Activities at ${seller?.name ?? ''}`}
                                >
                                    <PackageActivitiesSection
                                        rows={activities}
                                        arrival={sellerDates.arrival}
                                        departure={sellerDates.departure}
                                        errors={allErrors}
                                        onChange={(optionId, choice) =>
                                            setChoices((current) => ({
                                                ...current,
                                                [String(optionId)]: choice,
                                            }))
                                        }
                                    />
                                </FormSection>
                            )}

                            <FormSection title="Remarks and notes">
                                <RemarksFields
                                    idPrefix="package-remarks"
                                    kinds={remarkKinds}
                                    value={data.remarks}
                                    onChange={(value) =>
                                        form.setData('remarks', value)
                                    }
                                    errors={allErrors}
                                />
                                <Field>
                                    <FieldLabel htmlFor="package-notes">
                                        Notes
                                    </FieldLabel>
                                    <Textarea
                                        id="package-notes"
                                        maxLength={2000}
                                        value={data.notes}
                                        onChange={(event) =>
                                            form.setData(
                                                'notes',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </FormSection>

                            <FormSection
                                title="Package price"
                                description="The summary shows the price from the sheet. Change it only with a reason."
                            >
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <Field
                                        orientation="horizontal"
                                        className="w-auto"
                                    >
                                        <Switch
                                            id="package-change-price"
                                            checked={changePrice}
                                            onCheckedChange={setChangePrice}
                                        />
                                        <FieldLabel htmlFor="package-change-price">
                                            Change the package price
                                        </FieldLabel>
                                    </Field>
                                </div>
                                {changePrice && (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field
                                            data-invalid={
                                                !!errors.override_total
                                            }
                                        >
                                            <FieldLabel htmlFor="package-total">
                                                New total
                                            </FieldLabel>
                                            <MoneyInput
                                                id="package-total"
                                                value={data.override_total}
                                                onChange={(value) =>
                                                    form.setData(
                                                        'override_total',
                                                        value,
                                                    )
                                                }
                                                currency={currency}
                                                invalid={
                                                    !!errors.override_total
                                                }
                                            />
                                            <FieldError>
                                                {errors.override_total}
                                            </FieldError>
                                        </Field>
                                        <Field
                                            data-invalid={
                                                !!errors.override_reason
                                            }
                                        >
                                            <FieldLabel htmlFor="package-reason">
                                                Reason
                                            </FieldLabel>
                                            <Input
                                                id="package-reason"
                                                maxLength={500}
                                                value={data.override_reason}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'override_reason',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <FieldDescription>
                                                Saved in the reservation&apos;s
                                                History.
                                            </FieldDescription>
                                            <FieldError>
                                                {errors.override_reason}
                                            </FieldError>
                                        </Field>
                                    </div>
                                )}
                            </FormSection>
                        </div>

                        <aside className="h-fit xl:sticky xl:top-4">
                            <PackageSummaryRail
                                packageName={packageOption?.name ?? null}
                                fixedNights={packageOption?.fixedNights ?? null}
                                stays={[
                                    ...data.legs.map((leg, position) => ({
                                        name: leg.property_id
                                            ? leg.name
                                            : leg.hotel_name || leg.name,
                                        arrival: dates[position].arrival,
                                        departure: dates[position].departure,
                                        nights: nightsBetween(
                                            dates[position].arrival,
                                            dates[position].departure,
                                        ),
                                        kind: leg.kind,
                                        amount: hasChangedPrice(leg)
                                            ? (leg.override_total as string)
                                            : (stayQuotes[String(position)]
                                                  ?.total ?? null),
                                        quotedAmount: hasChangedPrice(leg)
                                            ? (stayQuotes[String(position)]
                                                  ?.total ?? null)
                                            : null,
                                    })),
                                    ...data.day_trips.map((dayTrip) => ({
                                        name: dayTrip.tourName,
                                        arrival: dayTrip.fields.tour_date,
                                        departure: dayTrip.fields.tour_date,
                                        nights: 0,
                                        kind: 'tour' as const,
                                        amount: dayTrip.total,
                                    })),
                                ]}
                                quote={answer}
                                loading={http.processing}
                                currency={currency}
                                overrideTotal={
                                    changePrice && data.override_total !== ''
                                        ? data.override_total
                                        : null
                                }
                                booker={
                                    guest?.fullName ?? data.booker.full_name
                                }
                                submitAction={submitButton('h-10 w-full')}
                            />
                        </aside>
                    </div>
                </div>

                <FormActions fixed stacked>
                    <Link
                        href={back.href}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Cancel
                    </Link>
                    {submitButton()}
                </FormActions>
            </form>
        </>
    );
}

PackageBooking.layout = (props: {
    property: App.Data.Property.PropertySummaryData;
}) => ({
    breadcrumbs: [
        { title: 'Reservations', href: index(props.property.code) },
        { title: 'New trip', href: create(props.property.code) },
    ],
});
