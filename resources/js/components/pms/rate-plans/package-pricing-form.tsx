import { MoneyText } from '@/components/pms/money-text';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2, TriangleAlert } from 'lucide-react';
import { Fragment, useState } from 'react';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { packageGuestGaps } from '@/components/pms/rate-plans/package-guest-gaps';
import { PricePartsFields } from '@/components/pms/rate-plans/price-parts-fields';
import type { PricePart } from '@/components/pms/rate-plans/price-parts-fields';
import { usePricePartsPreview } from '@/components/pms/rate-plans/use-price-parts-preview';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import { toast } from '@/components/ui/toast';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { update } from '@/routes/settings/rate-plans/pricing/package';
import { preview } from '@/routes/settings/rate-plans/pricing/parts';

type RatePlan = App.Data.Rates.RatePlanData;
type RoomType = App.Data.Rates.PackagePriceRoomTypeData;
type Price = App.Data.Rates.PackagePriceData;
type AgeGroup = App.Data.Property.PropertyAgeGroupData;
type WeekdayOption = { value: string; label: string; shortLabel: string };
type Row = {
    id: number | null;
    /** Null on a day package: a tour has no room type. */
    room_type_id: number | null;
    arrival_from: string;
    arrival_to: string;
    min_pax: string;
    max_pax: string;
    /** Fewest paying guests in one room for this price; empty for none. */
    min_guests: string;
    amount: string;
    /** Stay amount by age group id; empty uses the plan's child price. */
    child_amounts: Record<string, string>;
    /** What each part takes, by `partAmountKey`. */
    part_amounts: Record<string, string>;
};

/** A part's amount of the row's own price (no age group) or of a child's price. */
function partAmountKey(partKey: string, groupId: number | null): string {
    return `${partKey}|${groupId ?? ''}`;
}

/** A small money or count input of one price row, with its error under it. */
function RowInput({
    label,
    value,
    error,
    onChange,
    prefix,
    width = 'w-44',
    placeholder = '0.00',
    integer = false,
}: {
    label: string;
    value: string;
    error?: string;
    onChange: (value: string) => void;
    prefix?: string;
    width?: string;
    placeholder?: string;
    integer?: boolean;
}) {
    return (
        <>
            <InputGroup className={width}>
                {prefix !== undefined && (
                    <InputGroupAddon>{prefix}</InputGroupAddon>
                )}
                <InputGroupInput
                    aria-label={label}
                    type="number"
                    min={integer ? '1' : '0'}
                    max={integer ? '99' : '9999999999.99'}
                    step={integer ? '1' : '0.01'}
                    inputMode={integer ? 'numeric' : 'decimal'}
                    placeholder={placeholder}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    aria-invalid={!!error}
                />
            </InputGroup>
            <FieldError>{error}</FieldError>
        </>
    );
}

/**
 * The stay price of a package by room type and arrival period, and the weekdays guests can arrive on.
 */
export function PackagePricingForm({
    ratePlan,
    roomTypes: currentRoomTypes,
    prices,
    ageGroups = [],
    parts = [],
    chargeItems = [],
    splitPolicyFees = false,
    weekdays,
    weekdayOptions,
    currency,
    following = false,
}: {
    ratePlan: RatePlan;
    roomTypes: RoomType[];
    prices: Price[];
    /** The property's age groups, for a package charged per guest: each row can price a child of each group. */
    ageGroups?: AgeGroup[];
    /** The parts of the price charged on their own item. */
    parts?: App.Data.Rates.RatePlanPartData[];
    chargeItems?: App.Data.Rates.PricePartChargeItemData[];
    splitPolicyFees?: boolean;
    weekdays: string[];
    weekdayOptions: WeekdayOption[];
    currency: App.Data.Property.CurrencyData;
    /** A package that follows another has no prices of its own, so only its arrival days show. */
    following?: boolean;
}) {
    // The rows are read once, so the room types are too: one added back in another tab has prices this form does not
    // have, and must not show as empty here.
    const [roomTypes] = useState(currentRoomTypes);
    const form = useForm<{
        prices: Row[];
        parts: PricePart[];
        split_policy_fees: boolean;
        weekdays: string[];
    }>({
        prices: prices.map((price) => ({
            id: price.id,
            room_type_id: price.roomTypeId,
            arrival_from: price.arrivalFrom,
            arrival_to: price.arrivalTo,
            min_pax: price.minPax === null ? '' : String(price.minPax),
            max_pax: price.maxPax === null ? '' : String(price.maxPax),
            min_guests: price.minGuests === null ? '' : String(price.minGuests),
            amount: price.amount,
            child_amounts: { ...price.childAmounts },
            part_amounts: Object.fromEntries(
                price.partAmounts.map((amount) => [
                    partAmountKey(String(amount.partId), amount.ageGroupId),
                    amount.amount,
                ]),
            ),
        })),
        parts: parts.map((part) => ({
            key: String(part.id),
            id: part.id,
            name: part.name,
            charge_item_id: String(part.chargeItemId),
            single_supplement_amount: part.singleSupplementAmount,
        })),
        split_policy_fees: splitPolicyFees,
        weekdays,
    });
    const guard = useUnsavedChanges(form.isDirty);
    const rows = form.data.prices;
    const errors = form.errors as Record<string, string | undefined>;
    const perGuest = ratePlan.packageUnit === 'per_guest';
    const childGroups = perGuest ? ageGroups : [];
    const isDayTour = ratePlan.fixedNights === 0;
    const nights = isDayTour
        ? 'tour'
        : `${ratePlan.fixedNights} ${ratePlan.fixedNights === 1 ? 'night' : 'nights'}`;
    // A day package has no room types: its prices are one group, with no room type.
    const groups: {
        id: number | null;
        name: string;
        sellUnit: App.Enums.SellUnit;
    }[] = isDayTour
        ? [{ id: null, name: 'Tour', sellUnit: 'room' }]
        : roomTypes;

    const priceParts = form.data.parts;
    const previews = usePricePartsPreview(
        preview.url({ ratePlan: ratePlan.id }),
        rows.map((row) => ({
            amount: row.amount,
            parts: priceParts.map((part) => ({
                charge_item_id:
                    part.charge_item_id === ''
                        ? null
                        : Number(part.charge_item_id),
                amount: row.part_amounts[partAmountKey(part.key, null)] ?? '',
            })),
        })),
        priceParts.length > 0,
    );

    const setRows = (next: Row[]) => form.setData('prices', next);

    const setRow = (index: number, values: Partial<Row>) => {
        setRows(
            rows.map((row, position) =>
                position === index ? { ...row, ...values } : row,
            ),
        );
    };

    const addRow = (roomTypeId: number | null) => {
        setRows([
            ...rows,
            {
                id: null,
                room_type_id: roomTypeId,
                arrival_from: '',
                arrival_to: '',
                min_pax: '',
                max_pax: '',
                min_guests: '',
                amount: '',
                child_amounts: {},
                part_amounts: {},
            },
        ]);
    };

    const removeRow = (index: number) => {
        setRows(rows.filter((_, position) => position !== index));
    };

    const toggleWeekday = (value: string, checked: boolean) => {
        form.setData(
            'weekdays',
            checked
                ? [...form.data.weekdays, value]
                : form.data.weekdays.filter((day) => day !== value),
        );
    };

    const save = (onSaved?: () => void) => {
        form.transform((data) => ({
            ...data,
            package_unit: ratePlan.packageUnit,
            // A package that follows another reads its parts too.
            parts: following
                ? undefined
                : data.parts.map(({ key: _key, ...part }) => ({
                      ...part,
                      single_supplement_amount:
                          part.single_supplement_amount === ''
                              ? null
                              : part.single_supplement_amount,
                  })),
            split_policy_fees: following ? undefined : data.split_policy_fees,
            room_type_ids: roomTypes.map((roomType) => roomType.id),
            prices: data.prices.map((row) => ({
                ...row,
                min_pax: row.min_pax === '' ? null : row.min_pax,
                max_pax: row.max_pax === '' ? null : row.max_pax,
                min_guests: row.min_guests === '' ? null : row.min_guests,
                child_amounts: Object.entries(row.child_amounts)
                    .filter(([, amount]) => amount !== '')
                    .map(([groupId, amount]) => ({
                        property_age_group_id: Number(groupId),
                        amount,
                    })),
                part_amounts: data.parts.flatMap((part, index) =>
                    [null, ...childGroups.map((group) => group.id)].flatMap(
                        (groupId) => {
                            const amount =
                                row.part_amounts[
                                    partAmountKey(part.key, groupId)
                                ] ?? '';

                            return amount === ''
                                ? []
                                : [
                                      {
                                          part: index,
                                          property_age_group_id: groupId,
                                          amount,
                                      },
                                  ];
                        },
                    ),
                ),
            })),
        }));
        form.put(update.url({ ratePlan: ratePlan.id }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.setDefaults();
                onSaved?.();
            },
            // The field with the error can be far from the button, or not on the page.
            onError: (failed) =>
                toast.add({
                    title: `Pricing not saved. ${Object.values(failed)[0] ?? ''}`,
                    type: 'error',
                }),
        });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        save();
    };

    if (roomTypes.length === 0 && !following && !isDayTour) {
        return (
            <EmptyState
                title="No room types"
                description="Choose the room types this package sells on the Room types tab, then set their prices here."
            />
        );
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-6">
            <FieldSet>
                <FieldLegend variant="label">Arrival days</FieldLegend>
                <FieldDescription>
                    Guests can start this package on the ticked days. Tick all
                    seven to allow any day.
                </FieldDescription>
                <div className="flex flex-wrap gap-x-5 gap-y-3">
                    {weekdayOptions.map((day) => (
                        <Field
                            key={day.value}
                            orientation="horizontal"
                            className="w-auto"
                        >
                            <Checkbox
                                id={`weekday-${day.value}`}
                                checked={form.data.weekdays.includes(day.value)}
                                onCheckedChange={(checked) =>
                                    toggleWeekday(day.value, checked === true)
                                }
                            />
                            <FieldLabel htmlFor={`weekday-${day.value}`}>
                                {day.shortLabel}
                            </FieldLabel>
                        </Field>
                    ))}
                </div>
                <FieldError>{errors.weekdays}</FieldError>
            </FieldSet>
            {!following && (
                <PricePartsFields
                    parts={priceParts}
                    chargeItems={chargeItems}
                    showSupplement={
                        perGuest &&
                        ratePlan.singleSupplementPercent === null &&
                        Number(ratePlan.singleSupplement) > 0
                    }
                    splitPolicyFees={form.data.split_policy_fees}
                    currency={currency}
                    errors={errors}
                    onChange={(next) => form.setData('parts', next)}
                    onSplitPolicyFees={(split) =>
                        form.setData('split_policy_fees', split)
                    }
                />
            )}
            <FieldError>{errors.prices}</FieldError>
            {(following ? [] : groups).map((roomType) => {
                const group = rows
                    .map((row, index) => ({ row, index }))
                    .filter(({ row }) => row.room_type_id === roomType.id);
                // A room's fewest paying guests: a per-guest package's room, not a bed or a tour.
                const roomMinimum =
                    perGuest && !isDayTour && roomType.sellUnit === 'room';
                const guestGaps = packageGuestGaps(group.map(({ row }) => row));

                return (
                    <section
                        key={roomType.id ?? 'tour'}
                        className="flex flex-col gap-3"
                    >
                        <div>
                            <h3 className="text-sm font-medium">
                                {roomType.name}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Price of the {nights}{' '}
                                {perGuest
                                    ? roomType.sellUnit === 'bed'
                                        ? 'for each guest, one guest to a bed'
                                        : 'for each adult'
                                    : 'for the room'}
                                , by arrival date. Guests is the paying guests
                                of the whole booking (2, or 3 to 5); leave it
                                empty for any number.
                                {roomMinimum &&
                                    ' Fewest in room refuses a room with fewer paying guests (a family room priced for 3).'}
                                {childGroups.length > 0 &&
                                    ' A child price is for the stay; leave it empty to use the Children tab.'}
                            </p>
                        </div>
                        {guestGaps.map((message) => (
                            <p
                                key={message}
                                className="flex items-start gap-1.5 text-sm text-warning-text"
                            >
                                <TriangleAlert
                                    aria-hidden
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                {message}
                            </p>
                        ))}
                        <div className="overflow-auto rounded-lg border">
                            <Table>
                                {group.length > 0 && (
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Arrival dates</TableHead>
                                            <TableHead>Guests</TableHead>
                                            {roomMinimum && (
                                                <TableHead>
                                                    Fewest in room
                                                </TableHead>
                                            )}
                                            <TableHead>Price</TableHead>
                                            {childGroups.map((group) => (
                                                <TableHead key={group.id}>
                                                    {group.label} (
                                                    {group.minAge}–
                                                    {group.maxAge})
                                                </TableHead>
                                            ))}
                                            <TableHead className="w-12">
                                                <span className="sr-only">
                                                    Remove
                                                </span>
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                )}
                                <TableBody>
                                    {group.map(({ row, index }) => (
                                        <Fragment
                                            key={row.id ?? `new-${index}`}
                                        >
                                            <TableRow
                                                className={
                                                    priceParts.length > 0
                                                        ? 'border-b-0'
                                                        : undefined
                                                }
                                            >
                                                <TableCell className="align-top">
                                                    <DateRangePicker
                                                        className="w-80"
                                                        months={2}
                                                        unit="day"
                                                        placeholder="Pick arrival dates"
                                                        from={row.arrival_from}
                                                        to={row.arrival_to}
                                                        onChange={(from, to) =>
                                                            setRow(index, {
                                                                arrival_from:
                                                                    from,
                                                                arrival_to: to,
                                                            })
                                                        }
                                                        aria-invalid={
                                                            !!errors[
                                                                `prices.${index}.arrival_from`
                                                            ] ||
                                                            !!errors[
                                                                `prices.${index}.arrival_to`
                                                            ]
                                                        }
                                                    />
                                                    <FieldError>
                                                        {errors[
                                                            `prices.${index}.arrival_from`
                                                        ] ??
                                                            errors[
                                                                `prices.${index}.arrival_to`
                                                            ]}
                                                    </FieldError>
                                                </TableCell>
                                                <TableCell className="align-top">
                                                    <div className="flex items-start gap-1">
                                                        <div>
                                                            <RowInput
                                                                label="Fewest guests"
                                                                width="w-20"
                                                                placeholder="Any"
                                                                integer
                                                                value={
                                                                    row.min_pax
                                                                }
                                                                error={
                                                                    errors[
                                                                        `prices.${index}.min_pax`
                                                                    ]
                                                                }
                                                                onChange={(
                                                                    value,
                                                                ) =>
                                                                    setRow(
                                                                        index,
                                                                        {
                                                                            min_pax:
                                                                                value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </div>
                                                        <span className="py-2 text-muted-foreground">
                                                            –
                                                        </span>
                                                        <div>
                                                            <RowInput
                                                                label="Most guests"
                                                                width="w-20"
                                                                placeholder="Any"
                                                                integer
                                                                value={
                                                                    row.max_pax
                                                                }
                                                                error={
                                                                    errors[
                                                                        `prices.${index}.max_pax`
                                                                    ]
                                                                }
                                                                onChange={(
                                                                    value,
                                                                ) =>
                                                                    setRow(
                                                                        index,
                                                                        {
                                                                            max_pax:
                                                                                value,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        </div>
                                                    </div>
                                                </TableCell>
                                                {roomMinimum && (
                                                    <TableCell className="align-top">
                                                        <RowInput
                                                            label="Fewest guests in the room"
                                                            width="w-20"
                                                            placeholder="Any"
                                                            integer
                                                            value={
                                                                row.min_guests
                                                            }
                                                            error={
                                                                errors[
                                                                    `prices.${index}.min_guests`
                                                                ]
                                                            }
                                                            onChange={(value) =>
                                                                setRow(index, {
                                                                    min_guests:
                                                                        value,
                                                                })
                                                            }
                                                        />
                                                    </TableCell>
                                                )}
                                                <TableCell className="align-top">
                                                    <RowInput
                                                        label="Package price"
                                                        prefix={currency.code}
                                                        value={row.amount}
                                                        error={
                                                            errors[
                                                                `prices.${index}.amount`
                                                            ]
                                                        }
                                                        onChange={(value) =>
                                                            setRow(index, {
                                                                amount: value,
                                                            })
                                                        }
                                                    />
                                                </TableCell>
                                                {childGroups.map((group) => (
                                                    <TableCell
                                                        key={group.id}
                                                        className="align-top"
                                                    >
                                                        <RowInput
                                                            label={`${group.label} price`}
                                                            prefix={
                                                                currency.code
                                                            }
                                                            width="w-36"
                                                            placeholder="Plan price"
                                                            value={
                                                                row
                                                                    .child_amounts[
                                                                    String(
                                                                        group.id,
                                                                    )
                                                                ] ?? ''
                                                            }
                                                            onChange={(value) =>
                                                                setRow(index, {
                                                                    child_amounts:
                                                                        {
                                                                            ...row.child_amounts,
                                                                            [String(
                                                                                group.id,
                                                                            )]:
                                                                                value,
                                                                        },
                                                                })
                                                            }
                                                        />
                                                    </TableCell>
                                                ))}
                                                <TableCell className="align-top">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Remove period"
                                                        onClick={() =>
                                                            removeRow(index)
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                            {priceParts.map((part) => (
                                                <TableRow
                                                    key={part.key}
                                                    className="border-b-0"
                                                >
                                                    <TableCell
                                                        colSpan={
                                                            roomMinimum ? 3 : 2
                                                        }
                                                        className="text-right text-muted-foreground"
                                                    >
                                                        of which{' '}
                                                        {part.name ||
                                                            'new part'}
                                                    </TableCell>
                                                    {[null, ...childGroups].map(
                                                        (group) => (
                                                            <TableCell
                                                                key={
                                                                    group?.id ??
                                                                    'price'
                                                                }
                                                                className="align-top"
                                                            >
                                                                <RowInput
                                                                    label={`${part.name || 'New part'} in the ${group === null ? 'package' : group.label} price`}
                                                                    prefix={
                                                                        currency.code
                                                                    }
                                                                    width={
                                                                        group ===
                                                                        null
                                                                            ? undefined
                                                                            : 'w-36'
                                                                    }
                                                                    value={
                                                                        row
                                                                            .part_amounts[
                                                                            partAmountKey(
                                                                                part.key,
                                                                                group?.id ??
                                                                                    null,
                                                                            )
                                                                        ] ?? ''
                                                                    }
                                                                    onChange={(
                                                                        value,
                                                                    ) =>
                                                                        setRow(
                                                                            index,
                                                                            {
                                                                                part_amounts:
                                                                                    {
                                                                                        ...row.part_amounts,
                                                                                        [partAmountKey(
                                                                                            part.key,
                                                                                            group?.id ??
                                                                                                null,
                                                                                        )]:
                                                                                            value,
                                                                                    },
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            </TableCell>
                                                        ),
                                                    )}
                                                    <TableCell />
                                                </TableRow>
                                            ))}
                                            {priceParts.length > 0 && (
                                                <TableRow>
                                                    <TableCell
                                                        colSpan={
                                                            roomMinimum ? 3 : 2
                                                        }
                                                        className="text-right text-muted-foreground"
                                                    >
                                                        Your own part
                                                    </TableCell>
                                                    <TableCell
                                                        colSpan={
                                                            2 +
                                                            childGroups.length
                                                        }
                                                    >
                                                        {previews[index] ? (
                                                            <span className="tabular-nums">
                                                                {currency.code}{' '}
                                                                <MoneyText
                                                                    amount={
                                                                        previews[
                                                                            index
                                                                        ].own
                                                                    }
                                                                    currency={
                                                                        currency
                                                                    }
                                                                    plain
                                                                />
                                                                <span className="text-muted-foreground">
                                                                    {' '}
                                                                    · tax{' '}
                                                                    <MoneyText
                                                                        amount={
                                                                            previews[
                                                                                index
                                                                            ]
                                                                                .tax
                                                                        }
                                                                        currency={
                                                                            currency
                                                                        }
                                                                        plain
                                                                    />{' '}
                                                                    · total with
                                                                    tax{' '}
                                                                    <MoneyText
                                                                        amount={
                                                                            previews[
                                                                                index
                                                                            ]
                                                                                .total
                                                                        }
                                                                        currency={
                                                                            currency
                                                                        }
                                                                        plain
                                                                    />
                                                                </span>
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                –
                                                            </span>
                                                        )}
                                                        <FieldError>
                                                            {errors[
                                                                `prices.${index}.parts`
                                                            ] ??
                                                                childGroups
                                                                    .map(
                                                                        (
                                                                            group,
                                                                        ) =>
                                                                            errors[
                                                                                `prices.${index}.child_parts.${group.id}`
                                                                            ] &&
                                                                            `${group.label}: ${errors[`prices.${index}.child_parts.${group.id}`]}`,
                                                                    )
                                                                    .find(
                                                                        Boolean,
                                                                    )}
                                                        </FieldError>
                                                    </TableCell>
                                                </TableRow>
                                            )}
                                        </Fragment>
                                    ))}
                                    <TableRow>
                                        <TableCell
                                            colSpan={
                                                4 +
                                                childGroups.length +
                                                (roomMinimum ? 1 : 0)
                                            }
                                        >
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    addRow(roomType.id)
                                                }
                                            >
                                                <Plus data-icon="inline-start" />
                                                Add period
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                    </section>
                );
            })}
            <footer className="flex justify-end gap-2">
                <Button
                    type="submit"
                    disabled={form.processing}
                    focusableWhenDisabled
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    {following ? 'Save arrival days' : 'Save pricing'}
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
