import { useForm } from '@inertiajs/react';
import { ArrowLeftRight } from 'lucide-react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
    FieldTitle,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { update } from '@/routes/settings/rate-plans';

type RatePlan = App.Data.Rates.RatePlanData;

function AmountField({
    id,
    label,
    description,
    currency,
    value,
    error,
    onChange,
}: {
    id: string;
    label: string;
    description: string;
    currency: App.Data.Property.CurrencyData;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <InputGroup className="sm:max-w-60">
                <InputGroupAddon>{currency.code}</InputGroupAddon>
                <InputGroupInput
                    id={id}
                    type="number"
                    min="0"
                    max="9999999999.99"
                    step="0.01"
                    inputMode="decimal"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={!!error}
                />
            </InputGroup>
            <FieldDescription>{description}</FieldDescription>
            <FieldError>{error}</FieldError>
        </Field>
    );
}

/** A percent input with the same layout as an amount: empty for none. */
function PercentField({
    id,
    label,
    description,
    value,
    error,
    onChange,
}: {
    id: string;
    label: string;
    description: string;
    value: string;
    error?: string;
    onChange: (value: string) => void;
}) {
    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <InputGroup className="sm:max-w-60">
                <InputGroupInput
                    id={id}
                    type="number"
                    min="0"
                    max="500"
                    step="0.01"
                    inputMode="decimal"
                    placeholder="None"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={!!error}
                />
                <InputGroupAddon align="inline-end">%</InputGroupAddon>
            </InputGroup>
            <FieldDescription>{description}</FieldDescription>
            <FieldError>{error}</FieldError>
        </Field>
    );
}

/**
 * Name, description and the extra guest charges that fit the plan's pricing basis.
 * The pricing basis has its own Change dialog, open only while nothing uses the plan.
 */
export function DetailsForm({
    ratePlan,
    pricingType,
    onChangePricingType,
    currency,
    nightsLockedReason = null,
    groupRateOptions = [],
    onlineBooking = false,
    extraNightOptions = [],
    dropOutPricings = [],
    tourFacilityOptions = [],
}: {
    ratePlan: RatePlan;
    pricingType: App.Data.Rates.RatePlanPricingTypeData;
    /** Opens the Change pricing type dialog, which the page renders outside this form. */
    onChangePricingType: () => void;
    currency: App.Data.Property.CurrencyData;
    /** The plans a larger booking can switch to: active, with a fewest rooms set. */
    groupRateOptions?: EnumOption[];
    /** Why the nights of a package cannot change, or null when they can. */
    nightsLockedReason?: string | null;
    /** Show the Book online switch (the Booking engine is on and the user can manage the booking website). */
    onlineBooking?: boolean;
    /** A package's choices for nights added beyond it: the active nightly plans. */
    extraNightOptions?: EnumOption[];
    /** A package's choices for its price when guests drop out. */
    dropOutPricings?: EnumOption[];
    /** A day package's choices for the facility whose places a tour takes. */
    tourFacilityOptions?: EnumOption[];
}) {
    const form = useForm({
        name: ratePlan.name,
        description: ratePlan.description ?? '',
        extra_adult_amount: ratePlan.extraAdultAmount,
        extra_child_amount: ratePlan.extraChildAmount,
        single_supplement: ratePlan.singleSupplement,
        fixed_nights: String(ratePlan.fixedNights ?? ''),
        day_use_min_hours: String(ratePlan.dayUseMinHours ?? ''),
        day_use_max_hours: String(ratePlan.dayUseMaxHours ?? ''),
        day_use_from: ratePlan.dayUseFrom ?? '',
        day_use_until: ratePlan.dayUseUntil ?? '',
        min_rooms: ratePlan.minRooms === null ? '' : String(ratePlan.minRooms),
        max_rooms: ratePlan.maxRooms === null ? '' : String(ratePlan.maxRooms),
        group_rate_plan_id:
            ratePlan.groupRatePlanId === null
                ? ''
                : String(ratePlan.groupRatePlanId),
        bookable_online: ratePlan.bookableOnline,
        is_complimentary: ratePlan.isComplimentary,
        ...(ratePlan.pricingBasis === 'package'
            ? {
                  extra_night_rate_plan_id:
                      ratePlan.extraNightRatePlanId === null
                          ? ''
                          : String(ratePlan.extraNightRatePlanId),
                  extra_bed_night_rate_plan_id:
                      ratePlan.extraBedNightRatePlanId === null
                          ? ''
                          : String(ratePlan.extraBedNightRatePlanId),
                  drop_out_pricing: ratePlan.dropOutPricing as string,
                  single_supplement_percent:
                      ratePlan.singleSupplementPercent ?? '',
                  bed_single_supplement_percent:
                      ratePlan.bedSingleSupplementPercent ?? '',
                  child_with_one_adult_pays_adult:
                      ratePlan.childWithOneAdultPaysAdult,
                  tour_facility_id:
                      ratePlan.tourFacilityId === null
                          ? ''
                          : String(ratePlan.tourFacilityId),
              }
            : {}),
    });
    const guard = useUnsavedChanges(form.isDirty);
    const basis = ratePlan.pricingBasis;
    const isPackage = basis === 'package';
    const isDayUse = basis === 'day_use';
    const extraGuests =
        basis === 'per_room' ||
        (isPackage && ratePlan.packageUnit === 'per_room');
    const period = isPackage ? 'Per stay' : 'Per night';
    const hasRoomLimits = basis !== 'per_bed' && !isDayUse;

    const save = (onSaved?: () => void) => {
        form.put(update.url({ ratePlan: ratePlan.id }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.setDefaults();
                onSaved?.();
            },
        });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        save();
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5">
            <FieldGroup>
                <Field data-invalid={!!form.errors.name}>
                    <FieldLabel htmlFor="rate-plan-name">Name</FieldLabel>
                    <Input
                        id="rate-plan-name"
                        maxLength={100}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        aria-invalid={!!form.errors.name}
                    />
                    <FieldError>{form.errors.name}</FieldError>
                </Field>
                <Field data-invalid={!!form.errors.description}>
                    <FieldLabel htmlFor="rate-plan-description">
                        Description
                    </FieldLabel>
                    <Textarea
                        id="rate-plan-description"
                        maxLength={2000}
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                        aria-invalid={!!form.errors.description}
                    />
                    <FieldDescription>
                        Shown to guests and agents.
                    </FieldDescription>
                    <FieldError>{form.errors.description}</FieldError>
                </Field>
                <Field>
                    <FieldTitle>Pricing</FieldTitle>
                    <div className="flex flex-wrap items-center gap-3">
                        <span className="text-sm">{pricingType.label}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={
                                pricingType.lockedReason !== null ||
                                form.isDirty
                            }
                            aria-label="Change pricing type"
                            aria-describedby="pricing-type-note"
                            onClick={() => onChangePricingType()}
                        >
                            <ArrowLeftRight data-icon="inline-start" />
                            Change
                        </Button>
                    </div>
                    <FieldDescription id="pricing-type-note">
                        {pricingType.lockedReason ??
                            (form.isDirty
                                ? 'Save your changes first.'
                                : 'You can change it until the plan is booked or another plan uses it.')}
                    </FieldDescription>
                </Field>
                {hasRoomLimits && (
                    <Field
                        data-invalid={
                            !!form.errors.min_rooms || !!form.errors.max_rooms
                        }
                    >
                        <FieldLabel htmlFor="min_rooms">
                            Rooms per booking
                        </FieldLabel>
                        <div className="flex items-center gap-2">
                            <Input
                                id="min_rooms"
                                aria-label="Fewest rooms"
                                type="number"
                                min="1"
                                max="200"
                                inputMode="numeric"
                                placeholder="Any"
                                className="w-24"
                                value={form.data.min_rooms}
                                onChange={(event) =>
                                    form.setData(
                                        'min_rooms',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={!!form.errors.min_rooms}
                            />
                            <span className="text-sm text-muted-foreground">
                                to
                            </span>
                            <Input
                                id="max_rooms"
                                aria-label="Most rooms"
                                type="number"
                                min="1"
                                max="200"
                                inputMode="numeric"
                                placeholder="Any"
                                className="w-24"
                                value={form.data.max_rooms}
                                onChange={(event) =>
                                    form.setData((data) => ({
                                        ...data,
                                        max_rooms: event.target.value,
                                        group_rate_plan_id:
                                            event.target.value === ''
                                                ? ''
                                                : data.group_rate_plan_id,
                                    }))
                                }
                                aria-invalid={!!form.errors.max_rooms}
                            />
                        </div>
                        <FieldDescription>
                            For FIT and group rates, for example 1 to 4 rooms,
                            or 5 and more. Leave empty for any number of rooms.
                            Channel bookings ignore it.
                        </FieldDescription>
                        <FieldError>
                            {form.errors.min_rooms ?? form.errors.max_rooms}
                        </FieldError>
                    </Field>
                )}
                {hasRoomLimits && (
                    <Field data-invalid={!!form.errors.group_rate_plan_id}>
                        <FieldLabel htmlFor="group_rate_plan_id">
                            Larger bookings use
                        </FieldLabel>
                        <EnumSelect
                            id="group_rate_plan_id"
                            className="sm:max-w-sm"
                            options={groupRateOptions}
                            allLabel="No switch"
                            disabled={form.data.max_rooms === ''}
                            value={form.data.group_rate_plan_id}
                            onValueChange={(value) =>
                                form.setData('group_rate_plan_id', value)
                            }
                            aria-invalid={!!form.errors.group_rate_plan_id}
                        />
                        <FieldDescription>
                            {form.data.max_rooms === ''
                                ? 'Set the most rooms first.'
                                : groupRateOptions.length === 0
                                  ? 'No group rate to pick yet. Open the group rate plan, set its Rooms per booking to start above this plan (for example from 5, leave "to" empty) and save. It then shows here.'
                                  : `A booking with more than ${form.data.max_rooms} rooms switches its rooms on this rate to the group rate, at the desk and in the agent portal, and back when it has fewer.`}
                        </FieldDescription>
                        <FieldError>
                            {form.errors.group_rate_plan_id}
                        </FieldError>
                    </Field>
                )}
                {isPackage && (
                    <Field data-invalid={!!form.errors.fixed_nights}>
                        <FieldLabel htmlFor="fixed_nights">Nights</FieldLabel>
                        <Input
                            id="fixed_nights"
                            type="number"
                            min="0"
                            max="30"
                            inputMode="numeric"
                            className="sm:max-w-32"
                            disabled={nightsLockedReason !== null}
                            value={form.data.fixed_nights}
                            onChange={(event) =>
                                form.setData('fixed_nights', event.target.value)
                            }
                            aria-invalid={!!form.errors.fixed_nights}
                        />
                        <FieldDescription>
                            {nightsLockedReason ??
                                "The stay is fixed. The booking form sets departure to arrival plus these nights. 0 makes it a day tour, booked on a non-room reservation or a guest's reservation. Existing bookings keep their prices."}
                        </FieldDescription>
                        <FieldError>{form.errors.fixed_nights}</FieldError>
                    </Field>
                )}
                {isPackage && form.data.fixed_nights === '0' && (
                    <Field data-invalid={!!form.errors.tour_facility_id}>
                        <FieldLabel htmlFor="tour_facility_id">
                            Tour facility
                        </FieldLabel>
                        <EnumSelect
                            id="tour_facility_id"
                            className="sm:max-w-sm"
                            options={tourFacilityOptions}
                            allLabel="None (price only)"
                            value={form.data.tour_facility_id ?? ''}
                            onValueChange={(value) =>
                                form.setData('tour_facility_id', value)
                            }
                            aria-invalid={!!form.errors.tour_facility_id}
                        />
                        <FieldDescription>
                            The boat or van a tour takes places on, so it shows
                            on the run sheet and stops when full.
                        </FieldDescription>
                        <FieldError>{form.errors.tour_facility_id}</FieldError>
                    </Field>
                )}
                {isPackage && form.data.fixed_nights !== '0' && (
                    <Field
                        data-invalid={!!form.errors.extra_night_rate_plan_id}
                    >
                        <FieldLabel htmlFor="extra_night_rate_plan_id">
                            Extra nights
                        </FieldLabel>
                        <EnumSelect
                            id="extra_night_rate_plan_id"
                            className="sm:max-w-sm"
                            options={extraNightOptions}
                            allLabel="Not allowed"
                            value={form.data.extra_night_rate_plan_id ?? ''}
                            onValueChange={(value) =>
                                form.setData('extra_night_rate_plan_id', value)
                            }
                            aria-invalid={
                                !!form.errors.extra_night_rate_plan_id
                            }
                        />
                        <FieldDescription>
                            Nights added to a package booking (Extend, Change
                            dates) are priced on this plan. Moving or shortening
                            a booking keeps the package price.
                        </FieldDescription>
                        <FieldError>
                            {form.errors.extra_night_rate_plan_id}
                        </FieldError>
                    </Field>
                )}
                {isPackage && form.data.fixed_nights !== '0' && (
                    <Field
                        data-invalid={
                            !!form.errors.extra_bed_night_rate_plan_id
                        }
                    >
                        <FieldLabel htmlFor="extra_bed_night_rate_plan_id">
                            Extra nights for dorm beds
                        </FieldLabel>
                        <EnumSelect
                            id="extra_bed_night_rate_plan_id"
                            className="sm:max-w-sm"
                            options={extraNightOptions}
                            allLabel="Not allowed"
                            value={form.data.extra_bed_night_rate_plan_id ?? ''}
                            onValueChange={(value) =>
                                form.setData(
                                    'extra_bed_night_rate_plan_id',
                                    value,
                                )
                            }
                            aria-invalid={
                                !!form.errors.extra_bed_night_rate_plan_id
                            }
                        />
                        <FieldDescription>
                            The same for a guest on a bed of a room type sold by
                            the bed (a dorm).
                        </FieldDescription>
                        <FieldError>
                            {form.errors.extra_bed_night_rate_plan_id}
                        </FieldError>
                    </Field>
                )}
                {isPackage && (
                    <Field data-invalid={!!form.errors.drop_out_pricing}>
                        <FieldLabel htmlFor="drop_out_pricing">
                            When guests drop out
                        </FieldLabel>
                        <EnumSelect
                            id="drop_out_pricing"
                            className="sm:max-w-sm"
                            options={dropOutPricings}
                            value={form.data.drop_out_pricing ?? 'keep_price'}
                            onValueChange={(value) =>
                                form.setData('drop_out_pricing', value)
                            }
                            aria-invalid={!!form.errors.drop_out_pricing}
                        />
                        <FieldDescription>
                            When fewer guests come, the booking keeps its price
                            or the guests left pay their own tier. A guest added
                            always pays their price at the booking&apos;s new
                            pax tier.
                        </FieldDescription>
                        <FieldError>{form.errors.drop_out_pricing}</FieldError>
                    </Field>
                )}
                {isDayUse && (
                    <>
                        <div className="grid gap-4 sm:max-w-md sm:grid-cols-2">
                            <Field
                                data-invalid={!!form.errors.day_use_min_hours}
                            >
                                <FieldLabel htmlFor="day_use_min_hours">
                                    Hours sold, from
                                </FieldLabel>
                                <Input
                                    id="day_use_min_hours"
                                    type="number"
                                    min="1"
                                    max="24"
                                    inputMode="numeric"
                                    value={form.data.day_use_min_hours}
                                    onChange={(event) =>
                                        form.setData(
                                            'day_use_min_hours',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        !!form.errors.day_use_min_hours
                                    }
                                />
                                <FieldError>
                                    {form.errors.day_use_min_hours}
                                </FieldError>
                            </Field>
                            <Field
                                data-invalid={!!form.errors.day_use_max_hours}
                            >
                                <FieldLabel htmlFor="day_use_max_hours">
                                    Hours sold, to
                                </FieldLabel>
                                <Input
                                    id="day_use_max_hours"
                                    type="number"
                                    min="1"
                                    max="24"
                                    inputMode="numeric"
                                    value={form.data.day_use_max_hours}
                                    onChange={(event) =>
                                        form.setData(
                                            'day_use_max_hours',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={
                                        !!form.errors.day_use_max_hours
                                    }
                                />
                                <FieldError>
                                    {form.errors.day_use_max_hours}
                                </FieldError>
                            </Field>
                            <FieldDescription className="sm:col-span-2">
                                Whole hours. Changing them only affects new
                                bookings. Prices for hours outside the range
                                stay saved but are not offered.
                            </FieldDescription>
                        </div>
                        <div className="grid gap-4 sm:max-w-md sm:grid-cols-2">
                            <Field data-invalid={!!form.errors.day_use_from}>
                                <FieldLabel htmlFor="day_use_from">
                                    Sold between, from
                                </FieldLabel>
                                <Input
                                    id="day_use_from"
                                    type="time"
                                    value={form.data.day_use_from}
                                    onChange={(event) =>
                                        form.setData(
                                            'day_use_from',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!form.errors.day_use_from}
                                />
                                <FieldError>
                                    {form.errors.day_use_from}
                                </FieldError>
                            </Field>
                            <Field data-invalid={!!form.errors.day_use_until}>
                                <FieldLabel htmlFor="day_use_until">
                                    Sold between, until
                                </FieldLabel>
                                <Input
                                    id="day_use_until"
                                    type="time"
                                    value={form.data.day_use_until}
                                    onChange={(event) =>
                                        form.setData(
                                            'day_use_until',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={!!form.errors.day_use_until}
                                />
                                <FieldError>
                                    {form.errors.day_use_until}
                                </FieldError>
                            </Field>
                            <FieldDescription className="sm:col-span-2">
                                Optional. A block must start at or after the
                                first time and end at or before the second.
                                Leave both empty to sell all day.
                            </FieldDescription>
                        </div>
                    </>
                )}
                {extraGuests && (
                    <>
                        <AmountField
                            id="extra_adult_amount"
                            label="Extra adult"
                            description={`${period}, for each adult above the guests the room type includes.`}
                            currency={currency}
                            value={form.data.extra_adult_amount}
                            error={form.errors.extra_adult_amount}
                            onChange={(value) =>
                                form.setData('extra_adult_amount', value)
                            }
                        />
                        <AmountField
                            id="extra_child_amount"
                            label="Extra child"
                            description={`${period}, for each child above the guests the room type includes.`}
                            currency={currency}
                            value={form.data.extra_child_amount}
                            error={form.errors.extra_child_amount}
                            onChange={(value) =>
                                form.setData('extra_child_amount', value)
                            }
                        />
                    </>
                )}
                {(basis === 'per_guest' ||
                    (isPackage && ratePlan.packageUnit === 'per_guest')) && (
                    <AmountField
                        id="single_supplement"
                        label="Single supplement"
                        description={
                            isPackage
                                ? 'Per stay, added when one adult has the room. Not for beds. A percent below replaces it.'
                                : 'Per night, added when one adult stays alone and no price is set for one adult.'
                        }
                        currency={currency}
                        value={form.data.single_supplement}
                        error={form.errors.single_supplement}
                        onChange={(value) =>
                            form.setData('single_supplement', value)
                        }
                    />
                )}
                {isPackage && ratePlan.packageUnit === 'per_guest' && (
                    <>
                        <PercentField
                            id="single_supplement_percent"
                            label="Single supplement percent"
                            description="Per stay, a percent of the room type's adult price for that arrival, for example 30. Leave empty to use the amount above."
                            value={String(
                                form.data.single_supplement_percent ?? '',
                            )}
                            error={form.errors.single_supplement_percent}
                            onChange={(value) =>
                                form.setData('single_supplement_percent', value)
                            }
                        />
                        <PercentField
                            id="bed_single_supplement_percent"
                            label="Single supplement for a dorm bed"
                            description="Per stay, a percent of the bed price, when one guest books one bed alone. Leave empty for none."
                            value={String(
                                form.data.bed_single_supplement_percent ?? '',
                            )}
                            error={form.errors.bed_single_supplement_percent}
                            onChange={(value) =>
                                form.setData(
                                    'bed_single_supplement_percent',
                                    value,
                                )
                            }
                        />
                        <Field orientation="horizontal">
                            <Switch
                                id="rate-plan-child-as-adult"
                                checked={Boolean(
                                    form.data.child_with_one_adult_pays_adult,
                                )}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'child_with_one_adult_pays_adult',
                                        checked,
                                    )
                                }
                            />
                            <FieldContent>
                                <FieldLabel htmlFor="rate-plan-child-as-adult">
                                    A child with one adult pays as an adult
                                </FieldLabel>
                                <FieldDescription>
                                    One adult with a child: the first paying
                                    child pays the adult price, and there is no
                                    single supplement.
                                </FieldDescription>
                            </FieldContent>
                        </Field>
                    </>
                )}
                <Field orientation="horizontal">
                    <Switch
                        id="rate-plan-complimentary"
                        checked={form.data.is_complimentary}
                        onCheckedChange={(checked) =>
                            form.setData('is_complimentary', checked)
                        }
                    />
                    <FieldContent>
                        <FieldLabel htmlFor="rate-plan-complimentary">
                            Complimentary
                        </FieldLabel>
                        <FieldDescription>
                            The room is given free, for example house use or
                            staff. Its nights count as sold but stay out of ADR
                            in History &amp; forecast.
                        </FieldDescription>
                    </FieldContent>
                </Field>
                {onlineBooking && (
                    <Field orientation="horizontal">
                        <Switch
                            id="rate-plan-book-online"
                            checked={form.data.bookable_online}
                            onCheckedChange={(checked) =>
                                form.setData('bookable_online', checked)
                            }
                            disabled={!ratePlan.offerableOnline}
                        />
                        <FieldContent>
                            <FieldLabel htmlFor="rate-plan-book-online">
                                Book online
                            </FieldLabel>
                            <FieldDescription>
                                {ratePlan.offerableOnline
                                    ? 'Guests can book this plan on your booking website.'
                                    : 'Only active nightly plans open to everyone can be booked online.'}
                            </FieldDescription>
                        </FieldContent>
                    </Field>
                )}
            </FieldGroup>
            <footer className="flex justify-end">
                <Button
                    type="submit"
                    disabled={form.processing}
                    focusableWhenDisabled
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    Save details
                </Button>
            </footer>
            <UnsavedChangesDialog
                guard={guard}
                name={ratePlan.name}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </form>
    );
}
