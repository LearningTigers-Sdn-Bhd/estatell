import { useEffect } from 'react';
import { EnumSelect } from '@/components/pms/enum-select';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { BookingQuoteCell } from '@/components/pms/booking-quote-cell';
import { BookingUnitPicker } from '@/components/pms/reservations/booking-unit-picker';
import {
    plansFor,
    resizeAges,
    roomTypeOf,
} from '@/components/pms/reservations/booking-lines';
import type { BookingLine } from '@/components/pms/reservations/booking-lines';
import {
    dayUsePlanOptions,
    dayUseRoomTypes,
    endsAt,
    enteredEndsAt,
    isDayUseQuotable,
    isEnteredPlan,
    offerOptions,
    planIdFromSelect,
    planSelectValue,
    timeText,
} from '@/components/pms/reservations/day-use';
import {
    canChangePrice,
    lineError,
    lineHint,
} from '@/components/pms/reservations/line-price';
import { LinePriceRow } from '@/components/pms/reservations/line-price-row';
import { useBookingQuote } from '@/components/pms/reservations/use-booking-quote';
import { useDayUseOffers } from '@/components/pms/reservations/use-day-use-offers';
import { useEnteredSwitch } from '@/components/pms/reservations/use-entered-switch';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * The columns of a day use line from `lg`: room type, rate plan, hours, room, adults, children, rate and remove.
 * `DayUseLinesHeader` uses the same template. Below `2xl` the cells stack and show their labels.
 */
export const DAY_USE_LINE_COLUMNS =
    'sm:grid-cols-2 2xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1.1fr)_4rem_4rem_minmax(0,12rem)_2rem]';

/** The header of the day use lines table. Hidden below `lg`, where each cell shows its own label. */
export function DayUseLinesHeader() {
    return (
        <div
            className={`hidden gap-3 border-b bg-muted px-3 py-2 text-xs font-medium text-muted-foreground 2xl:grid ${DAY_USE_LINE_COLUMNS}`}
        >
            <span>Room type</span>
            <span>Rate plan</span>
            <span>Hours</span>
            <span>Room</span>
            <span>Adults</span>
            <span>Children</span>
            <span className="text-right">Rate</span>
            <span />
        </div>
    );
}

type Options = App.Data.Reservations.AddUnitOptionsData;
type Quote = App.Data.Reservations.BookingQuoteData;
type Errors = Record<string, string | undefined>;

/**
 * One day use line: a room type and a day use plan, the hours the plan sells on the date from the start time with their
 * prices, the room (required, free for those hours), the party and the server's rate with an optional override. With
 * **No plan · enter price** the hours are typed and so is the price. There is no discount and no beds.
 */
export function DayUseLineRow({
    index,
    line,
    options,
    companyId,
    date,
    start,
    currency,
    errors,
    takenIds,
    canRemove,
    onChange,
    onRemove,
    onQuote,
}: {
    index: number;
    line: BookingLine;
    options: Options;
    companyId: string;
    /** The day of the block, `Y-m-d`. */
    date: string;
    /** The start of the block, `H:i`. */
    start: string;
    currency: App.Data.Property.CurrencyData | null;
    errors: Errors;
    takenIds: Set<string>;
    canRemove: boolean;
    onChange: (patch: Partial<BookingLine>) => void;
    onRemove: () => void;
    onQuote: (key: string, quote: Quote | null) => void;
}) {
    const roomTypes = dayUseRoomTypes(options.roomTypes);
    const roomType = roomTypeOf(line, roomTypes);
    const plans = plansFor(
        options.ratePlans,
        line.room_type_id,
        companyId,
        true,
    );
    const entered = isEnteredPlan(line.rate_plan_id, roomType);
    const { offers, loaded } = useDayUseOffers(
        line.room_type_id,
        entered ? '' : line.rate_plan_id,
        date,
        start,
    );
    const planName =
        entered || line.rate_plan_id === ''
            ? null
            : (plans.find((plan) => String(plan.id) === line.rate_plan_id)
                  ?.name ?? null);
    const { note, clear } = useEnteredSwitch({
        roomType,
        planName,
        offers,
        loaded,
        hours: line.hours,
        onSwitch: (ratePlanId) => onChange({ rate_plan_id: ratePlanId }),
        onUnsold: () => onChange({ hours: '', room_id: '' }),
    });
    const quotable = isDayUseQuotable(line, date, start);
    const { quote, loading } = useBookingQuote(
        line,
        date,
        date,
        false,
        quotable,
        start,
    );
    const money = (amount: string) =>
        new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency: currency?.code ?? 'MYR',
        }).format(Number(amount));
    const error = (field: string) => errors[`lines.${index}.${field}`];
    const problem = lineError(quote, 1, 'No room is free for these hours.');
    const showsPrice =
        entered ||
        loading ||
        canChangePrice(quote, line.override_total) ||
        (quotable && problem === null);
    const ends = entered
        ? enteredEndsAt(start, line.hours)
        : endsAt(offers, line.hours);
    const agesError = Object.entries(errors).find(([key]) =>
        key.startsWith(`lines.${index}.child_ages`),
    )?.[1];

    useEffect(() => {
        onQuote(line.key, quote);

        return () => onQuote(line.key, null);
    }, [line.key, quote, onQuote]);

    return (
        <div className={`grid gap-3 p-3 ${DAY_USE_LINE_COLUMNS}`}>
            <Field data-invalid={!!error('room_type_id')}>
                <FieldLabel
                    htmlFor={`line-${index}-room_type_id`}
                    className="2xl:sr-only"
                >
                    Room type
                </FieldLabel>
                <SearchableSelect
                    id={`line-${index}-room_type_id`}
                    placeholder="Select room type"
                    options={roomTypes.map((type) => ({
                        value: String(type.id),
                        label: type.name,
                    }))}
                    value={line.room_type_id}
                    onValueChange={(value) => {
                        const sold = plansFor(
                            options.ratePlans,
                            value,
                            companyId,
                            true,
                        );

                        onChange({
                            room_type_id: value,
                            rate_plan_id:
                                sold.length === 1 ? String(sold[0].id) : '',
                            hours: '',
                            room_id: '',
                            child_ages: [],
                        });
                    }}
                    invalid={!!error('room_type_id')}
                    clearable={false}
                />
                <FieldError>{error('room_type_id')}</FieldError>
            </Field>
            <Field data-invalid={!!error('rate_plan_id')}>
                <FieldLabel
                    htmlFor={`line-${index}-rate_plan_id`}
                    className="2xl:sr-only"
                >
                    Rate plan
                </FieldLabel>
                <SearchableSelect
                    id={`line-${index}-rate_plan_id`}
                    placeholder="Select plan"
                    options={dayUsePlanOptions(plans, roomType)}
                    value={planSelectValue(line.rate_plan_id, roomType)}
                    onValueChange={(value) => {
                        clear();
                        onChange({
                            rate_plan_id: planIdFromSelect(value, roomType),
                            hours: '',
                            room_id: '',
                        });
                    }}
                    disabled={line.room_type_id === ''}
                    invalid={!!error('rate_plan_id')}
                    clearable={false}
                />
                {note && entered && (
                    <p className="text-xs text-muted-foreground">{note}</p>
                )}
                <FieldError>{error('rate_plan_id')}</FieldError>
            </Field>
            <Field data-invalid={!!error('hours')}>
                <FieldLabel
                    htmlFor={`line-${index}-hours`}
                    className="2xl:sr-only"
                >
                    Hours
                </FieldLabel>
                {entered ? (
                    <Input
                        id={`line-${index}-hours`}
                        type="number"
                        min={1}
                        max={23}
                        step={1}
                        placeholder="e.g. 5"
                        value={line.hours}
                        onChange={(event) =>
                            onChange({ hours: event.target.value, room_id: '' })
                        }
                        aria-invalid={!!error('hours')}
                    />
                ) : (
                    <EnumSelect
                        id={`line-${index}-hours`}
                        placeholder={
                            loaded && offers.length === 0
                                ? 'No hours sold'
                                : 'Select hours'
                        }
                        options={offerOptions(offers, money)}
                        value={line.hours}
                        onValueChange={(value) =>
                            onChange({ hours: value, room_id: '' })
                        }
                        disabled={offers.length === 0}
                        aria-invalid={!!error('hours')}
                    />
                )}
                {ends && (
                    <p className="text-xs text-muted-foreground">
                        Ends {timeText(ends)}
                    </p>
                )}
                <FieldError>{error('hours')}</FieldError>
            </Field>
            <Field data-invalid={!!error('room_id')}>
                <FieldLabel
                    htmlFor={`line-${index}-room_id`}
                    className="2xl:sr-only"
                >
                    Room
                </FieldLabel>
                <BookingUnitPicker
                    searchable
                    id={`line-${index}-room_id`}
                    label="Room"
                    roomTypeId={line.room_type_id}
                    arrival={date}
                    departure={date}
                    dayUse={{ start, hours: line.hours }}
                    value={line.room_id}
                    onChange={(value) => onChange({ room_id: value })}
                    emptyLabel="Select room"
                    takenIds={takenIds}
                    invalid={!!error('room_id')}
                />
                <FieldError>{error('room_id')}</FieldError>
            </Field>
            <Field data-invalid={!!error('adults')}>
                <FieldLabel
                    htmlFor={`line-${index}-adults`}
                    className="2xl:sr-only"
                >
                    Adults
                </FieldLabel>
                <Input
                    id={`line-${index}-adults`}
                    type="number"
                    min={1}
                    max={99}
                    aria-label="Adults"
                    title={roomType ? `Up to ${roomType.maxAdults}` : undefined}
                    value={line.adults}
                    onChange={(event) =>
                        onChange({ adults: event.target.value })
                    }
                    aria-invalid={!!error('adults')}
                />
                <FieldError>{error('adults')}</FieldError>
            </Field>
            <Field>
                <FieldLabel
                    htmlFor={`line-${index}-children`}
                    className="2xl:sr-only"
                >
                    Children
                </FieldLabel>
                <Input
                    id={`line-${index}-children`}
                    type="number"
                    min={0}
                    max={20}
                    aria-label="Children"
                    title={
                        roomType ? `Up to ${roomType.maxChildren}` : undefined
                    }
                    value={line.child_ages.length}
                    onChange={(event) =>
                        onChange({
                            child_ages: resizeAges(
                                line.child_ages,
                                Number.parseInt(event.target.value, 10) || 0,
                            ),
                        })
                    }
                />
            </Field>
            {line.child_ages.length > 0 && (
                <Field
                    className="col-span-full 2xl:order-1"
                    data-invalid={agesError !== undefined}
                >
                    <FieldLabel>Children's ages</FieldLabel>
                    <div className="flex flex-wrap gap-2">
                        {line.child_ages.map((age, child) => (
                            <Input
                                key={child}
                                type="number"
                                min={0}
                                max={17}
                                className="w-20"
                                aria-label={`Age of child ${child + 1}`}
                                value={age}
                                onChange={(event) =>
                                    onChange({
                                        child_ages: line.child_ages.map(
                                            (current, position) =>
                                                position === child
                                                    ? event.target.value
                                                    : current,
                                        ),
                                    })
                                }
                                aria-invalid={
                                    !!error(`child_ages.${child}`) ||
                                    !!error('child_ages')
                                }
                            />
                        ))}
                    </div>
                    <FieldError>{agesError}</FieldError>
                </Field>
            )}

            <LinePriceRow
                error={problem}
                label={
                    quotable
                        ? `Price for ${line.hours} ${line.hours === '1' ? 'hour' : 'hours'}`
                        : lineHint(line, true)
                }
                canRemove={canRemove}
                onRemove={onRemove}
            >
                <div
                    className={cn(
                        !showsPrice && 'max-2xl:hidden',
                        entered && 'w-64 2xl:w-full',
                    )}
                >
                    <BookingQuoteCell
                        quote={quote}
                        loading={loading}
                        currency={currency}
                        overrideTotal={line.override_total}
                        overrideReason={line.override_reason}
                        onOverrideChange={onChange}
                        canOverride={canChangePrice(quote, line.override_total)}
                        emptyText={problem === null ? undefined : null}
                        errors={errors}
                        index={index}
                        enteredPrice={entered}
                    />
                </div>
            </LinePriceRow>
        </div>
    );
}
