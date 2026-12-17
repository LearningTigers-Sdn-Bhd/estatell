import { Info, Plus, Trash2, TriangleAlert } from 'lucide-react';
import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { facilityPickerOptions } from '@/components/pms/facility-picker-options';
import { MoneyInput } from '@/components/pms/money-input';
import { MoneyText } from '@/components/pms/money-text';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';

type Facility = App.Data.Facilities.FacilityOptionData;
type LineQuote = App.Data.Facilities.FacilityBookingQuoteData;

/** One facility line of the New event page, as the form keeps it. `key` only tells rows apart. */
export type FacilityLine = {
    key: string;
    facility_id: string;
    booking_date: string;
    starts_at: string;
    ends_at: string;
    quantity: string;
    unit_amount: string;
};

export function newFacilityLine(bookingDate: string): FacilityLine {
    return {
        key: Math.random().toString(36).slice(2),
        facility_id: '',
        booking_date: bookingDate,
        starts_at: '',
        ends_at: '',
        quantity: '1',
        unit_amount: '',
    };
}

/** True when the line's facility is charged by hand, so it sends no price. */
export function chargedByHand(line: FacilityLine, facilities: Facility[]) {
    const facility = facilities.find(
        (one) => String(one.id) === line.facility_id,
    );

    return facility !== undefined && facility.listPrice === null;
}

const sessionKey = (startsAt: string, endsAt: string) =>
    `${startsAt}-${endsAt}`;

/**
 * The columns of a line from `2xl`: facility, date, time or session, quantity, price, amount and remove. The header row uses the
 * same template. Below `2xl` the cells stack and show their labels, like the booking form's lines.
 */
const LINE_COLUMNS =
    'sm:grid-cols-2 2xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1.2fr)_minmax(0,1.6fr)_5rem_minmax(0,1.1fr)_minmax(0,0.9fr)_2rem]';

function FacilityLinesHeader() {
    return (
        <div
            className={`hidden gap-3 border-b bg-muted px-3 py-2 text-xs font-medium text-muted-foreground 2xl:grid ${LINE_COLUMNS}`}
        >
            <span>Activity or facility</span>
            <span>Date</span>
            <span>Time</span>
            <span>Qty</span>
            <span>Price</span>
            <span className="text-right">Amount</span>
            <span />
        </div>
    );
}

/**
 * The Amount cell of a line: the amount before tax, and an info button whose Popover shows how it adds up, the taxes
 * and the total, like the room price on New reservation. All numbers come from the server quote.
 */
function LineAmount({
    facilityName,
    chargedByHand,
    unitAmount,
    quote,
    currency,
}: {
    facilityName: string | null;
    chargedByHand: boolean;
    unitAmount: string;
    quote: LineQuote | null;
    currency: App.Data.Property.CurrencyData | null;
}) {
    return (
        <div className="flex flex-col gap-1 2xl:items-end">
            <span className="text-sm font-medium 2xl:sr-only">Amount</span>
            {chargedByHand ? (
                <p className="py-2 text-sm text-muted-foreground">
                    Charge by hand
                </p>
            ) : quote?.amount ? (
                <div className="flex items-center gap-1">
                    <MoneyText
                        amount={quote.amount}
                        currency={currency}
                        plain
                    />
                    <Popover>
                        <PopoverTrigger
                            render={
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={`Show how the ${facilityName ?? 'line'} amount adds up`}
                                />
                            }
                        >
                            <Info />
                        </PopoverTrigger>
                        <PopoverContent className="w-72" align="end">
                            <div className="flex flex-col gap-2 text-sm">
                                {facilityName && (
                                    <p className="font-medium">
                                        {facilityName}
                                    </p>
                                )}
                                <div className="flex justify-between gap-3">
                                    <span className="text-muted-foreground">
                                        {quote.breakdown} ×{' '}
                                        <MoneyText
                                            amount={unitAmount}
                                            currency={currency}
                                            plain
                                        />
                                    </span>
                                    <MoneyText
                                        amount={quote.amount}
                                        currency={currency}
                                        plain
                                    />
                                </div>
                                {quote.taxes.map((tax) => (
                                    <div
                                        key={tax.name}
                                        className="flex justify-between gap-3"
                                    >
                                        <span className="text-muted-foreground">
                                            {tax.inclusive
                                                ? `incl. ${tax.name}`
                                                : tax.name}
                                        </span>
                                        <MoneyText
                                            amount={tax.amount}
                                            currency={currency}
                                            plain
                                        />
                                    </div>
                                ))}
                                {quote.total && (
                                    <>
                                        <Separator />
                                        <div className="flex justify-between gap-3 font-medium">
                                            <span>Total</span>
                                            <MoneyText
                                                amount={quote.total}
                                                currency={currency}
                                            />
                                        </div>
                                    </>
                                )}
                            </div>
                        </PopoverContent>
                    </Popover>
                </div>
            ) : (
                <p className="py-2 text-sm text-muted-foreground">–</p>
            )}
        </div>
    );
}

/**
 * The Activities & facilities table of the New event page, in the style of the booking form's lines: a header row, one row
 * per line with its server quote (price, refusal, Tentative warning, places left) and a footer that adds a line. The
 * browser calculates nothing. Errors arrive as `bookings.{index}.{field}`.
 * See docs/33-facilities/03-events-and-event-folios.md#new-event-page.
 */
export function EventFacilityLines({
    lines,
    onChange,
    facilities,
    startsOn,
    endsOn,
    quotes,
    errors,
    currency,
}: {
    lines: FacilityLine[];
    onChange: (lines: FacilityLine[]) => void;
    facilities: Facility[];
    startsOn: string;
    endsOn: string;
    /** The quote of each line, in the same order, or nothing while it loads. */
    quotes: LineQuote[] | null;
    errors: Partial<Record<string, string>>;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const facilityOptions = facilityPickerOptions(facilities);

    const change = (index: number, changes: Partial<FacilityLine>) =>
        onChange(
            lines.map((line, at) =>
                at === index ? { ...line, ...changes } : line,
            ),
        );

    return (
        <div className="overflow-hidden rounded-lg border">
            {lines.length > 0 && <FacilityLinesHeader />}
            <div className="divide-y">
                {lines.map((line, index) => {
                    const facility = facilities.find(
                        (one) => String(one.id) === line.facility_id,
                    );
                    const quote = quotes?.[index] ?? null;
                    const error = (field: string) =>
                        errors[`bookings.${index}.${field}`];
                    const id = (field: string) => `line-${line.key}-${field}`;
                    const sessionOptions: EnumOption[] = (
                        facility?.sessions ?? []
                    ).map((session) => {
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
                                    : `${session.startsAt}–${session.endsAt} · ${places.left} left`,
                        };
                    });

                    return (
                        <div
                            key={line.key}
                            className={`grid items-start gap-3 p-3 ${LINE_COLUMNS}`}
                        >
                            <Field data-invalid={!!error('facility_id')}>
                                <FieldLabel
                                    htmlFor={id('facility')}
                                    className="2xl:sr-only"
                                >
                                    Activity or facility
                                </FieldLabel>
                                <EnumSelect
                                    id={id('facility')}
                                    options={facilityOptions}
                                    value={line.facility_id}
                                    onValueChange={(value) =>
                                        change(index, {
                                            facility_id: value,
                                            starts_at: '',
                                            ends_at: '',
                                            unit_amount:
                                                facilities.find(
                                                    (one) =>
                                                        String(one.id) ===
                                                        value,
                                                )?.listPrice ?? '',
                                        })
                                    }
                                    placeholder="Choose an activity or facility"
                                    aria-invalid={!!error('facility_id')}
                                />
                                <FieldError>{error('facility_id')}</FieldError>
                            </Field>
                            <Field data-invalid={!!error('booking_date')}>
                                <FieldLabel
                                    htmlFor={id('date')}
                                    className="2xl:sr-only"
                                >
                                    Date
                                </FieldLabel>
                                <DatePicker
                                    id={id('date')}
                                    value={line.booking_date}
                                    onChange={(value) =>
                                        change(index, { booking_date: value })
                                    }
                                    min={startsOn}
                                    max={endsOn}
                                    placeholder="e.g. 12/12/2026"
                                    aria-invalid={!!error('booking_date')}
                                />
                                <FieldError>{error('booking_date')}</FieldError>
                            </Field>
                            {(facility?.sessions.length ?? 0) > 0 ? (
                                <Field data-invalid={!!error('starts_at')}>
                                    <FieldLabel
                                        htmlFor={id('session')}
                                        className="2xl:sr-only"
                                    >
                                        Session
                                    </FieldLabel>
                                    <EnumSelect
                                        id={id('session')}
                                        options={sessionOptions}
                                        value={
                                            line.starts_at === ''
                                                ? ''
                                                : sessionKey(
                                                      line.starts_at,
                                                      line.ends_at,
                                                  )
                                        }
                                        onValueChange={(value) => {
                                            const [startsAt, endsAt] =
                                                value.split('-');

                                            change(index, {
                                                starts_at: startsAt,
                                                ends_at: endsAt,
                                            });
                                        }}
                                        placeholder="Choose a session"
                                        aria-invalid={!!error('starts_at')}
                                    />
                                    <FieldError>
                                        {error('starts_at')}
                                    </FieldError>
                                </Field>
                            ) : (
                                <Field
                                    data-invalid={
                                        !!error('starts_at') ||
                                        !!error('ends_at')
                                    }
                                >
                                    <FieldLabel
                                        htmlFor={id('from')}
                                        className="2xl:sr-only"
                                    >
                                        Time
                                    </FieldLabel>
                                    <div className="flex items-center gap-1">
                                        <Input
                                            id={id('from')}
                                            type="time"
                                            aria-label="From"
                                            value={line.starts_at}
                                            onChange={(event) =>
                                                change(index, {
                                                    starts_at:
                                                        event.target.value,
                                                })
                                            }
                                            aria-invalid={!!error('starts_at')}
                                        />
                                        <span className="text-muted-foreground">
                                            –
                                        </span>
                                        <Input
                                            type="time"
                                            aria-label="To"
                                            value={line.ends_at}
                                            onChange={(event) =>
                                                change(index, {
                                                    ends_at: event.target.value,
                                                })
                                            }
                                            aria-invalid={!!error('ends_at')}
                                        />
                                    </div>
                                    <FieldError>
                                        {error('starts_at') ?? error('ends_at')}
                                    </FieldError>
                                </Field>
                            )}
                            <Field data-invalid={!!error('quantity')}>
                                <FieldLabel
                                    htmlFor={id('quantity')}
                                    className="2xl:sr-only"
                                >
                                    Qty
                                </FieldLabel>
                                <Input
                                    id={id('quantity')}
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    placeholder="e.g. 20"
                                    value={line.quantity}
                                    onChange={(event) =>
                                        change(index, {
                                            quantity: event.target.value,
                                        })
                                    }
                                    aria-invalid={!!error('quantity')}
                                />
                                <FieldError>{error('quantity')}</FieldError>
                            </Field>
                            <Field data-invalid={!!error('unit_amount')}>
                                <FieldLabel
                                    htmlFor={id('price')}
                                    className="2xl:sr-only"
                                >
                                    Price
                                </FieldLabel>
                                {facility && facility.listPrice === null ? (
                                    <p className="py-2 text-sm text-muted-foreground">
                                        Charge by hand
                                    </p>
                                ) : (
                                    <MoneyInput
                                        id={id('price')}
                                        currency={currency}
                                        value={line.unit_amount}
                                        onChange={(value) =>
                                            change(index, {
                                                unit_amount: value,
                                            })
                                        }
                                        disabled={facility === undefined}
                                        invalid={!!error('unit_amount')}
                                    />
                                )}
                                {facility && facility.listPrice !== null && (
                                    <FieldDescription>
                                        {facility.rateBasisLabel}
                                    </FieldDescription>
                                )}
                                <FieldError>{error('unit_amount')}</FieldError>
                            </Field>
                            <LineAmount
                                facilityName={facility?.name ?? null}
                                chargedByHand={
                                    facility !== undefined &&
                                    facility.listPrice === null
                                }
                                unitAmount={line.unit_amount}
                                quote={quote}
                                currency={currency}
                            />
                            <div className="flex items-start justify-end">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={`Remove ${facility?.name ?? 'this line'}`}
                                    onClick={() =>
                                        onChange(
                                            lines.filter(
                                                (_, at) => at !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                            {(quote?.refusal || quote?.warning) && (
                                <div
                                    className="flex flex-col gap-1 text-sm sm:col-span-full"
                                    aria-live="polite"
                                >
                                    {quote.refusal && (
                                        <p className="flex items-center gap-1.5 text-destructive">
                                            <TriangleAlert className="size-4" />
                                            {quote.refusal}
                                        </p>
                                    )}
                                    {quote.warning && (
                                        <p className="flex items-center gap-1.5 text-muted-foreground">
                                            <TriangleAlert className="size-4" />
                                            {quote.warning}
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
            <div
                className={`flex items-center justify-between gap-3 bg-muted/50 px-3 py-2 ${lines.length > 0 ? 'border-t' : ''}`}
            >
                <FieldDescription>
                    {lines.length === 0
                        ? 'No facility bookings yet.'
                        : `${lines.length} ${lines.length === 1 ? 'booking' : 'bookings'}`}
                </FieldDescription>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        onChange([...lines, newFacilityLine(startsOn)])
                    }
                >
                    <Plus data-icon="inline-start" />
                    Add facility
                </Button>
            </div>
        </div>
    );
}
