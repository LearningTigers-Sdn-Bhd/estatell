import { EmailSuggestionHint } from '@/components/pms/email-suggestion-hint';
import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import { PackagePlus, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CreditOverrideField } from '@/components/pms/city-ledger/credit-override-field';
import { CompanySelect } from '@/components/pms/company-select';
import { CountrySelect } from '@/components/pms/country-select';
import { DatePicker } from '@/components/pms/date-picker';
import { DateText } from '@/components/pms/date-text';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormActions } from '@/components/pms/form-actions';
import { FormSection } from '@/components/pms/form-section';
import { announceFormError, FormError } from '@/components/pms/form-error';
import { GuestPicker } from '@/components/pms/guest-picker';
import { MoneyInput } from '@/components/pms/money-input';
import { PageHeader } from '@/components/pms/page-header';
import { PackageActivitiesSection } from '@/components/pms/reservations/package-activities-section';
import {
    activitiesPayload,
    activityRows,
} from '@/components/pms/reservations/package-activities';
import type { ActivityChoice } from '@/components/pms/reservations/package-activities';
import {
    legDates,
    legRows,
} from '@/components/pms/reservations/package-booking';
import type { PackageLegRow } from '@/components/pms/reservations/package-booking';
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
import { Badge } from '@/components/ui/badge';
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
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { index } from '@/routes/reservations';
import { create, quote, store } from '@/routes/reservations/package';

type PackageOption = App.Data.Packages.PackageBookingOptionData;
type Guest = App.Data.Guests.GuestOptionData;

type Props = {
    packages: PackageOption[];
    activities: App.Data.Reservations.PackageActivityOptionData[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    today: string;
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
                    <EnumSelect
                        id={`package-room-${position}-type-${lodge.position}`}
                        className="w-56"
                        options={lodge.options}
                        allLabel="As in the itinerary"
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

/**
 * New package booking: one package across this lodge, partner lodges of the group and third-party hotels. It starts
 * from the package's itinerary; staff change the start date, nights, rooms and activities, then confirm. This lodge
 * holds the fixed package price; partner lodges book at 0.00. The server checks every rule on save.
 */
export default function PackageBooking({
    packages,
    activities: activityOptions,
    sources,
    today,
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
    const first = packages.find((option) =>
        planOpenToCompany(option.access, ''),
    );
    const [guest, setGuest] = useState<Guest | null>(null);
    const [changePrice, setChangePrice] = useState(false);
    const [choices, setChoices] = useState<Record<string, ActivityChoice>>({});
    const form = useForm({
        rate_plan_id: first ? String(first.id) : '',
        booking_source_id: sources[0] ? String(sources[0].id) : '',
        external_reference: '',
        start_date: today,
        legs: first ? legRows(first) : ([] as PackageLegRow[]),
        rooms: [newRoom()] as RoomParty[],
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
    const dates = legDates(data.legs, data.start_date);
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
    const roomLodges: RoomLodge[] = data.legs.flatMap((leg, position) =>
        leg.property_id
            ? [
                  {
                      position,
                      name: leg.name,
                      options: packageOption?.legs[position]?.roomTypes ?? [],
                  },
              ]
            : [],
    );
    // A package limited to some companies is offered once one of them is picked, as on the booking form.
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
    const quoteKey = JSON.stringify([
        data.rate_plan_id,
        data.start_date,
        seller?.room_type_id,
        roomsBody(data.rooms, sellerIndex),
    ]);

    useEffect(() => {
        if (!seller?.room_type_id || data.rate_plan_id === '') {
            return;
        }

        http.transform(() => ({
            rate_plan_id: data.rate_plan_id,
            start_date: data.start_date,
            room_type_id: seller.room_type_id,
            rooms: roomsBody(data.rooms, sellerIndex),
        }));
        http.post(quote.url())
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
            legs: option ? legRows(option) : [],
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

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((values) => ({
            rate_plan_id: values.rate_plan_id,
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
                hotel_name: leg.property_id ? null : leg.hotel_name,
                confirmation_number: leg.confirmation_number || null,
            })),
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
            Book package
        </Button>
    );

    if (packages.length === 0) {
        return (
            <div className="p-4">
                <Head title="New package booking" />
                <PageHeader
                    title="New package booking"
                    description="No package has an itinerary yet. Add stays on a package's Itinerary tab in Settings › Rate plans."
                    back={{ href: index(), label: 'Reservations' }}
                />
            </div>
        );
    }

    return (
        <>
            <Head title="New package booking" />
            <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
                <div
                    scroll-region=""
                    className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 pb-12"
                >
                    <PageHeader
                        title="New package booking"
                        description="One package across lodges. This lodge holds the package price; partner lodges book their nights at 0.00."
                        back={{ href: index(), label: 'Reservations' }}
                    />
                    <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                        <div className="flex flex-col gap-8">
                            <FormError errors={allErrors} />

                            <FormSection
                                title="Package"
                                description="The package, its first day and where the booking came from."
                            >
                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <Field data-invalid={!!errors.rate_plan_id}>
                                        <FieldLabel htmlFor="package-plan">
                                            Package
                                        </FieldLabel>
                                        <EnumSelect
                                            id="package-plan"
                                            name="rate_plan_id"
                                            options={openPackages.map(
                                                (option) => ({
                                                    value: String(option.id),
                                                    label: option.name,
                                                }),
                                            )}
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
                                    <Field>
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
                                        <EnumSelect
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
                                    </Field>
                                </div>
                            </FormSection>

                            {(companies.length > 0 ||
                                salesPeople.length > 0 ||
                                marketSegments.length > 0) && (
                                <FormSection
                                    title="Agent and billing"
                                    description="For a travel agent's booking. The agent pays the package; partner lodges stay at 0.00."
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
                                                        const stillOpen =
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
                                description="Each stay starts the day the one before it ends. Partner lodges book at 0.00; a third-party hotel is an itinerary row only."
                            >
                                <div className="overflow-auto rounded-lg border">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Stay</TableHead>
                                                <TableHead>Dates</TableHead>
                                                <TableHead>Nights</TableHead>
                                                <TableHead>
                                                    Room type or hotel
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {data.legs.map((leg, position) => {
                                                const option =
                                                    packageOption?.legs[
                                                        position
                                                    ];

                                                return (
                                                    <TableRow key={position}>
                                                        <TableCell className="align-top">
                                                            <div className="flex flex-col gap-1 pt-1.5">
                                                                <span className="font-medium">
                                                                    {leg.name}
                                                                </span>
                                                                <span>
                                                                    {leg.is_seller ? (
                                                                        <Badge>
                                                                            Package
                                                                            price
                                                                        </Badge>
                                                                    ) : leg.property_id ? (
                                                                        <Badge variant="secondary">
                                                                            Partner
                                                                            ·
                                                                            0.00
                                                                        </Badge>
                                                                    ) : (
                                                                        <Badge variant="outline">
                                                                            Itinerary
                                                                            only
                                                                        </Badge>
                                                                    )}
                                                                </span>
                                                            </div>
                                                            <FieldError>
                                                                {
                                                                    allErrors[
                                                                        `legs.${position}`
                                                                    ]
                                                                }
                                                            </FieldError>
                                                        </TableCell>
                                                        <TableCell className="pt-4 align-top">
                                                            <span className="flex items-center gap-1">
                                                                <DateText
                                                                    date={
                                                                        dates[
                                                                            position
                                                                        ]
                                                                            .arrival
                                                                    }
                                                                />
                                                                →
                                                                <DateText
                                                                    date={
                                                                        dates[
                                                                            position
                                                                        ]
                                                                            .departure
                                                                    }
                                                                />
                                                            </span>
                                                        </TableCell>
                                                        <TableCell className="align-top">
                                                            <Input
                                                                type="number"
                                                                min="1"
                                                                max="30"
                                                                inputMode="numeric"
                                                                aria-label={`${leg.name} nights`}
                                                                className="w-20"
                                                                value={
                                                                    leg.nights
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setLeg(
                                                                        position,
                                                                        {
                                                                            nights: event
                                                                                .target
                                                                                .value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </TableCell>
                                                        <TableCell className="align-top">
                                                            {leg.property_id ? (
                                                                <EnumSelect
                                                                    aria-label={`${leg.name} room type`}
                                                                    className="w-56"
                                                                    options={
                                                                        option?.roomTypes ??
                                                                        []
                                                                    }
                                                                    value={
                                                                        leg.room_type_id
                                                                    }
                                                                    onValueChange={(
                                                                        value,
                                                                    ) =>
                                                                        setLeg(
                                                                            position,
                                                                            {
                                                                                room_type_id:
                                                                                    value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            ) : (
                                                                <div className="flex flex-wrap gap-2">
                                                                    <Input
                                                                        aria-label="Hotel name"
                                                                        className="w-56"
                                                                        maxLength={
                                                                            150
                                                                        }
                                                                        value={
                                                                            leg.hotel_name
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setLeg(
                                                                                position,
                                                                                {
                                                                                    hotel_name:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                            )
                                                                        }
                                                                    />
                                                                    <Input
                                                                        aria-label="Confirmation number"
                                                                        placeholder="Confirmation no."
                                                                        className="w-40"
                                                                        maxLength={
                                                                            60
                                                                        }
                                                                        value={
                                                                            leg.confirmation_number
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setLeg(
                                                                                position,
                                                                                {
                                                                                    confirmation_number:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                            )
                                                                        }
                                                                    />
                                                                </div>
                                                            )}
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                </div>
                            </FormSection>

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
                                        />
                                        <FieldDescription>
                                            Or leave it empty and enter a new
                                            guest below. Each partner lodge gets
                                            its own copy of the guest.
                                        </FieldDescription>
                                    </Field>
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
                                stays={data.legs.map((leg, position) => ({
                                    name: leg.property_id
                                        ? leg.name
                                        : leg.hotel_name || leg.name,
                                    arrival: dates[position].arrival,
                                    departure: dates[position].departure,
                                    nights:
                                        Number.parseInt(leg.nights, 10) || 0,
                                    kind: leg.is_seller
                                        ? 'seller'
                                        : leg.property_id
                                          ? 'partner'
                                          : 'hotel',
                                }))}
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

                <FormActions fixed>
                    <Link
                        href={index()}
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
        { title: 'New package booking', href: create(props.property.code) },
    ],
});
