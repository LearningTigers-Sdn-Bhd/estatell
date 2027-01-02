import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';

type Quote = App.Data.Packages.PackageQuoteData;

/** One stay of the itinerary as the summary lists it. */
export type SummaryStay = {
    name: string;
    arrival: string;
    departure: string;
    nights: number;
    kind: 'seller' | 'partner' | 'stay' | 'hotel' | 'tour';
    /** A paid stay's price from its own lodge's quote, or null until it is priced. */
    amount?: string | null;
    /** The lodge's price when staff changed a paid stay's price, shown struck through. */
    quotedAmount?: string | null;
};

function Row({
    label,
    children,
    strong = false,
}: {
    label: React.ReactNode;
    children: React.ReactNode;
    strong?: boolean;
}) {
    return (
        <div className="flex items-baseline justify-between gap-3 text-sm">
            <dt className={strong ? 'font-medium' : 'text-muted-foreground'}>
                {label}
            </dt>
            <dd className={strong ? 'font-medium' : undefined}>{children}</dd>
        </div>
    );
}

/** A unit price inside a label: "1,068.00". */
function amountText(amount: string): string {
    return new Intl.NumberFormat(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(amount));
}

function tierLabel(quote: Quote): string | null {
    if (quote.payingPax === null) {
        return null;
    }

    const range =
        quote.minPax === null && quote.maxPax === null
            ? 'any number'
            : quote.maxPax === null
              ? `${quote.minPax}+ pax`
              : `${quote.minPax ?? 1}–${quote.maxPax} pax`;

    return `${quote.payingPax} paying ${quote.payingPax === 1 ? 'guest' : 'guests'} · ${range} price`;
}

function partyLabel(room: App.Data.Packages.PackageQuoteRoomData): string {
    const people = [
        `${room.adults} ${room.adults === 1 ? 'adult' : 'adults'}`,
        ...(room.children > 0
            ? [`${room.children} ${room.children === 1 ? 'child' : 'children'}`]
            : []),
    ].join(', ');

    return room.beds > 1 ? `${room.beds} beds · ${people}` : people;
}

/**
 * The trip's summary, beside the form as on the booking form: the itinerary with what each stay costs (a paid stay at
 * its own lodge's price), the package's price broken down by room (adults, each child, the single supplement, beds)
 * from the server's quote, the pax tier it was read from, and the trip total. A changed price replaces the total. Tax shows "from folio". Display
 * only: the server prices the booking again on save.
 */
export function PackageSummaryRail({
    packageName,
    fixedNights,
    stays,
    quote,
    loading,
    currency,
    overrideTotal,
    booker,
    submitAction,
}: {
    packageName: string | null;
    fixedNights: number | null;
    stays: SummaryStay[];
    quote: Quote | null;
    loading: boolean;
    currency: App.Data.Property.CurrencyData | null;
    /** The total staff typed with Change the package price, or null. */
    overrideTotal: string | null;
    booker: string;
    submitAction: React.ReactNode;
}) {
    const priced = quote !== null && quote.total !== null;
    const tier = quote ? tierLabel(quote) : null;
    const hasPackage = stays.some((stay) => stay.kind === 'seller');
    const paidStays = stays.filter(
        (stay) => stay.kind === 'stay' || stay.kind === 'tour',
    );
    const packageTotal = hasPackage
        ? (overrideTotal ?? quote?.total ?? null)
        : '0';
    // The trip total: the package price plus every paid stay, once each is priced. Display only.
    const total =
        packageTotal === null || paidStays.some((stay) => !stay.amount)
            ? null
            : paidStays
                  .reduce(
                      (sum, stay) => sum + Number(stay.amount),
                      Number(packageTotal),
                  )
                  .toFixed(2);

    return (
        <Card>
            <CardHeader>
                <CardTitle>Summary</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                {packageName && (
                    <div className="flex flex-col gap-1 text-sm">
                        <span className="font-medium">{packageName}</span>
                        {fixedNights !== null && (
                            <span className="text-muted-foreground">
                                Priced as {fixedNights}{' '}
                                {fixedNights === 1 ? 'night' : 'nights'}
                            </span>
                        )}
                    </div>
                )}

                <ol className="flex flex-col gap-2" aria-label="Itinerary">
                    {stays.map((stay, index) => (
                        <li
                            key={index}
                            className="flex flex-col gap-0.5 text-sm"
                        >
                            <span className="flex items-center justify-between gap-2">
                                <span className="truncate">{stay.name}</span>
                                {stay.kind === 'seller' ? (
                                    <Badge variant="secondary">
                                        Package price
                                    </Badge>
                                ) : stay.kind === 'stay' ||
                                  stay.kind === 'tour' ? (
                                    <span className="flex gap-2 tabular-nums">
                                        {stay.quotedAmount && (
                                            <span className="text-muted-foreground line-through">
                                                <MoneyText
                                                    amount={stay.quotedAmount}
                                                    currency={currency}
                                                />
                                            </span>
                                        )}
                                        {stay.amount ? (
                                            <MoneyText
                                                amount={stay.amount}
                                                currency={currency}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </span>
                                ) : stay.kind === 'partner' ? (
                                    <span className="text-muted-foreground tabular-nums">
                                        <MoneyText
                                            amount="0"
                                            currency={currency}
                                        />
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground">
                                        Itinerary only
                                    </span>
                                )}
                            </span>
                            <span className="flex gap-1 text-muted-foreground tabular-nums">
                                <DateText date={stay.arrival} />
                                {stay.kind === 'tour' ? (
                                    ' · day trip'
                                ) : (
                                    <>
                                        {' '}
                                        → <DateText
                                            date={stay.departure}
                                        /> ·{' '}
                                        {stay.nights}{' '}
                                        {stay.nights === 1 ? 'night' : 'nights'}
                                    </>
                                )}
                            </span>
                        </li>
                    ))}
                </ol>

                <Separator />

                {!hasPackage ? null : loading ? (
                    <Spinner />
                ) : priced ? (
                    <div className="flex flex-col gap-3">
                        {quote.rooms.map((room, index) => (
                            <dl key={index} className="flex flex-col gap-1">
                                <Row
                                    strong
                                    label={
                                        <span className="flex flex-col">
                                            <span>{room.roomType}</span>
                                            <span className="text-xs font-normal text-muted-foreground">
                                                {partyLabel(room)}
                                            </span>
                                        </span>
                                    }
                                >
                                    <MoneyText
                                        amount={room.total}
                                        currency={currency}
                                    />
                                </Row>
                                {room.parts.map((part, partIndex) => (
                                    <Row
                                        key={partIndex}
                                        label={
                                            part.quantity > 1
                                                ? `${part.label} · ${part.quantity} × ${amountText(part.unitAmount)}`
                                                : part.label
                                        }
                                    >
                                        <span className="tabular-nums">
                                            {Number(part.amount) === 0 ? (
                                                'free'
                                            ) : (
                                                <MoneyText
                                                    amount={part.amount}
                                                    currency={currency}
                                                    plain
                                                />
                                            )}
                                        </span>
                                    </Row>
                                ))}
                            </dl>
                        ))}
                        {tier && (
                            <p className="text-xs text-muted-foreground">
                                {tier}
                            </p>
                        )}
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {quote?.error ?? 'Pick the package and the rooms.'}
                    </p>
                )}

                {hasPackage && <Separator />}

                <dl className="flex flex-col gap-2">
                    {overrideTotal !== null && quote?.total && (
                        <Row label="Package price">
                            <span className="text-muted-foreground line-through">
                                <MoneyText
                                    amount={quote.total}
                                    currency={currency}
                                />
                            </span>
                        </Row>
                    )}
                    <Row label="Tax">
                        <span className="text-muted-foreground">
                            from folio
                        </span>
                    </Row>
                    <Row
                        strong
                        label={
                            overrideTotal !== null
                                ? 'Changed total'
                                : paidStays.length > 0
                                  ? 'Trip total'
                                  : 'Total'
                        }
                    >
                        {total !== null ? (
                            <MoneyText amount={total} currency={currency} />
                        ) : (
                            '—'
                        )}
                    </Row>
                </dl>

                {submitAction}

                <Separator />
                <div className="flex flex-col gap-1 text-sm">
                    <span className="font-medium">Guests</span>
                    <span className="flex justify-between gap-3">
                        <span>
                            {booker || 'Booker'}
                            <span className="text-muted-foreground">
                                {' '}
                                · booker
                            </span>
                        </span>
                    </span>
                </div>
            </CardContent>
        </Card>
    );
}
