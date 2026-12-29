import { useCallback, useEffect, useMemo } from 'react';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { BookingQuoteCell } from '@/components/pms/booking-quote-cell';
import { BookingUnitPicker } from '@/components/pms/reservations/booking-unit-picker';
import { WholeDormPicker } from '@/components/pms/reservations/whole-dorm-picker';
import {
    chargeableQuote,
    isQuotable,
    plansFor,
    resizeAges,
    resizeBeds,
    roomTypeOf,
    nightsBetween,
} from '@/components/pms/reservations/booking-lines';
import type {
    BookingLine,
    QuoteParty,
} from '@/components/pms/reservations/booking-lines';
import {
    canChangePrice,
    lineError,
    lineHint,
} from '@/components/pms/reservations/line-price';
import { LinePriceRow } from '@/components/pms/reservations/line-price-row';
import { useBookingQuote } from '@/components/pms/reservations/use-booking-quote';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * The columns of a line from `lg`: room type, rate plan, room or beds, adults, children, rate and remove. The header row in
 * `BookingLinesHeader` uses the same template. Below `2xl` the cells stack and show their labels.
 */
export const LINE_COLUMNS =
    'sm:grid-cols-2 2xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1.3fr)_minmax(0,1fr)_4.5rem_4.5rem_minmax(0,12rem)_2rem]';

/** The header of the lines table. Hidden below `2xl`, where each cell shows its own label. */
export function BookingLinesHeader() {
    return (
        <div
            className={`hidden gap-3 border-b bg-muted px-3 py-2 text-xs font-medium text-muted-foreground 2xl:grid ${LINE_COLUMNS}`}
        >
            <span>Room type</span>
            <span>Rate plan</span>
            <span>Room / Bed</span>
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
 * One booking line: room type and rate plan, the party, the rooms or beds, and the server's rate. A dorm line asks for
 * the number of beds and one bed for each, and a room line asks for adults, children and their ages.
 */
export function BookingLineRow({
    index,
    line,
    options,
    companyId,
    arrival,
    departure,
    currency,
    errors,
    emptyPickLabel,
    takenIds,
    canRemove,
    onChange,
    onRemove,
    onQuote,
    goLiveDate = null,
    walkIn = false,
    roomCount = null,
    party = null,
}: {
    index: number;
    line: BookingLine;
    options: Options;
    /** The booking's company id as text, or an empty string: it decides which linked plans show. */
    companyId: string;
    arrival: string;
    departure: string;
    currency: App.Data.Property.CurrencyData | null;
    errors: Errors;
    emptyPickLabel: string;
    takenIds: Set<string>;
    canRemove: boolean;
    onChange: (patch: Partial<BookingLine>) => void;
    onRemove: () => void;
    onQuote: (key: string, quote: Quote | null) => void;
    /** Migrated stay only: nights before this date are never charged, so they show no price and leave the totals. */
    goLiveDate?: string | null;
    /** A walk-in: the pickers mark rooms that are not ready. */
    walkIn?: boolean;
    /** Rooms in the booking: plans with Rooms per booking that do not fit are hidden, except the one picked. */
    roomCount?: number | null;
    /** The booking's whole party on this line's package plan, for a pax tier. */
    party?: QuoteParty | null;
}) {
    const roomType = roomTypeOf(line, options.roomTypes);
    const isBed = roomType?.isBed === true;
    const plans = plansFor(
        options.ratePlans,
        line.room_type_id,
        companyId,
        false,
        roomCount,
        line.rate_plan_id,
    );
    const quotable = isQuotable(line, arrival, departure);
    const { quote: quoted, loading } = useBookingQuote(
        line,
        arrival,
        departure,
        isBed,
        quotable,
        null,
        party,
    );
    const quote = useMemo(
        () =>
            chargeableQuote(
                quoted,
                goLiveDate,
                isBed ? Number.parseInt(line.beds, 10) || 1 : 1,
            ),
        [quoted, goLiveDate, isBed, line.beds],
    );
    const error = (field: string) => errors[`lines.${index}.${field}`];
    const beds = isBed
        ? resizeBeds(line.bed_ids, Number.parseInt(line.beds, 10) || 1)
        : [];

    useEffect(() => {
        onQuote(line.key, quote);

        return () => onQuote(line.key, null);
    }, [line.key, quote, onQuote]);

    const bedCount = Number.parseInt(line.beds, 10) || 1;
    const wholeDorm = isBed && (line.whole_room_id ?? '') !== '';
    const nights = nightsBetween(arrival, departure);
    const problem = lineError(
        quote,
        isBed ? bedCount : 1,
        'No unit is free for these dates.',
    );
    const showsPrice =
        loading ||
        canChangePrice(quote, line.override_total) ||
        (quotable && problem === null);
    const onWholeDorm = useCallback(
        (roomId: string, count: number) =>
            onChange(
                roomId === ''
                    ? { whole_room_id: '', beds: '1', bed_ids: [''] }
                    : {
                          whole_room_id: roomId,
                          beds: String(count),
                          bed_ids: [],
                      },
            ),
        [onChange],
    );
    const agesError = Object.entries(errors).find(([key]) =>
        key.startsWith(`lines.${index}.child_ages`),
    )?.[1];

    return (
        <div className={`grid gap-3 p-3 ${LINE_COLUMNS}`}>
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
                    options={options.roomTypes.map((type) => ({
                        value: String(type.id),
                        label: type.name,
                    }))}
                    value={line.room_type_id}
                    onValueChange={(value) =>
                        onChange({
                            room_type_id: value,
                            rate_plan_id: '',
                            room_id: '',
                            bed_ids: [],
                            child_ages: [],
                        })
                    }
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
                    placeholder="Select rate plan"
                    options={plans.map((plan) => ({
                        value: String(plan.id),
                        label: plan.name,
                    }))}
                    value={line.rate_plan_id}
                    onValueChange={(value) => onChange({ rate_plan_id: value })}
                    disabled={line.room_type_id === ''}
                    invalid={!!error('rate_plan_id')}
                    clearable={false}
                />
                <FieldError>{error('rate_plan_id')}</FieldError>
            </Field>

            {isBed ? (
                <>
                    <Field data-invalid={!!error('beds')}>
                        <FieldLabel
                            htmlFor={`line-${index}-beds`}
                            className="2xl:sr-only"
                        >
                            Beds
                        </FieldLabel>
                        <Input
                            id={`line-${index}-beds`}
                            type="number"
                            min={1}
                            max={99}
                            placeholder="Beds"
                            aria-label="Number of beds"
                            value={line.beds}
                            disabled={wholeDorm}
                            onChange={(event) =>
                                onChange({
                                    beds: event.target.value,
                                    bed_ids: resizeBeds(
                                        line.bed_ids,
                                        Number.parseInt(
                                            event.target.value,
                                            10,
                                        ) || 1,
                                    ),
                                })
                            }
                            aria-invalid={!!error('beds')}
                        />
                        <FieldError>{error('beds')}</FieldError>
                    </Field>
                    <Field
                        className="2xl:col-span-2"
                        data-invalid={!!error('whole_room_id')}
                    >
                        <FieldLabel
                            htmlFor={`line-${index}-whole_room_id`}
                            className="2xl:sr-only"
                        >
                            Whole dorm
                        </FieldLabel>
                        <WholeDormPicker
                            id={`line-${index}-whole_room_id`}
                            roomTypeId={line.room_type_id}
                            arrival={arrival}
                            departure={departure}
                            value={line.whole_room_id ?? ''}
                            onChange={onWholeDorm}
                            invalid={!!error('whole_room_id')}
                        />
                        <FieldError>{error('whole_room_id')}</FieldError>
                    </Field>
                </>
            ) : (
                <>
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
                            arrival={arrival}
                            departure={departure}
                            value={line.room_id}
                            onChange={(value) => onChange({ room_id: value })}
                            emptyLabel={emptyPickLabel}
                            takenIds={takenIds}
                            invalid={!!error('room_id')}
                            walkIn={walkIn}
                        />
                        <FieldError>{error('room_id')}</FieldError>
                    </Field>
                    <div className="grid grid-cols-2 gap-3 2xl:contents">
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
                                title={
                                    roomType
                                        ? `Up to ${roomType.maxAdults}`
                                        : undefined
                                }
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
                                    roomType
                                        ? `Up to ${roomType.maxChildren}`
                                        : undefined
                                }
                                value={line.child_ages.length}
                                onChange={(event) =>
                                    onChange({
                                        child_ages: resizeAges(
                                            line.child_ages,
                                            Number.parseInt(
                                                event.target.value,
                                                10,
                                            ) || 0,
                                        ),
                                    })
                                }
                            />
                        </Field>
                    </div>
                </>
            )}

            {isBed && !wholeDorm && (
                <div className="col-span-full grid gap-3 sm:grid-cols-2 2xl:order-1 2xl:grid-cols-3">
                    {beds.map((bedId, bed) => (
                        <Field
                            key={bed}
                            data-invalid={!!error(`bed_ids.${bed}`)}
                        >
                            <FieldLabel htmlFor={`line-${index}-bed-${bed}`}>
                                Bed {bed + 1}
                            </FieldLabel>
                            <BookingUnitPicker
                                searchable
                                id={`line-${index}-bed-${bed}`}
                                label={`Bed ${bed + 1}`}
                                roomTypeId={line.room_type_id}
                                arrival={arrival}
                                departure={departure}
                                value={bedId}
                                onChange={(value) =>
                                    onChange({
                                        bed_ids: beds.map((current, position) =>
                                            position === bed ? value : current,
                                        ),
                                    })
                                }
                                emptyLabel={emptyPickLabel}
                                takenIds={takenIds}
                                invalid={!!error(`bed_ids.${bed}`)}
                                walkIn={walkIn}
                            />
                            <FieldError>{error(`bed_ids.${bed}`)}</FieldError>
                        </Field>
                    ))}
                </div>
            )}

            {!isBed && line.child_ages.length > 0 && (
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
                    !quotable
                        ? lineHint(line, false)
                        : goLiveDate === null
                          ? `Price for ${nights} ${nights === 1 ? 'night' : 'nights'}`
                          : 'Price'
                }
                canRemove={canRemove}
                onRemove={onRemove}
            >
                <div className={cn(!showsPrice && 'max-2xl:hidden')}>
                    <BookingQuoteCell
                        quote={quote}
                        goLiveDate={goLiveDate}
                        loading={loading}
                        currency={currency}
                        overrideTotal={line.override_total}
                        overrideReason={line.override_reason}
                        overrideLabel={
                            wholeDorm
                                ? 'Stay total of the whole dorm'
                                : 'Stay total of one unit'
                        }
                        onOverrideChange={onChange}
                        canOverride={canChangePrice(quote, line.override_total)}
                        emptyText={problem === null ? undefined : null}
                        errors={errors}
                        index={index}
                    />
                </div>
            </LinePriceRow>
        </div>
    );
}
