import { Link } from '@inertiajs/react';
import { BedDouble, CircleCheck, Clock, ExternalLink } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';

type Room = {
    room_type_id: number;
    rate_plan_id: number;
    room: string;
    plan: string;
    total: string;
    currency: string;
    current_choice?: boolean;
};

type SetRoom = {
    room_type_id: number;
    room: string;
    adults: number;
    child_ages: number[];
};

type SetPlan = {
    rate_plan_id: number;
    plan: string;
    total: string;
    currency: string;
    current_choice?: boolean;
};

type RoomSet = {
    name: string;
    room_type_ids: number[];
    rooms: SetRoom[];
    plans: SetPlan[];
};

type Rooms = {
    nights: number;
    adults: number;
    rooms: Room[];
    room_sets?: RoomSet[];
};

type Quote = {
    sent: boolean;
    url: string;
    room: string;
    plan: string;
    arrival_date: string;
    departure_date: string;
    adults: number;
    child_ages?: number[];
    rooms?: { room: string; adults: number; child_ages: number[] }[];
    total: string;
    currency: string;
};

/** "2 adults" or "3 adults, 2 children". */
function party(adults: number, childAges: number[] = []): string {
    const grown = `${adults} ${adults === 1 ? 'adult' : 'adults'}`;

    return childAges.length === 0
        ? grown
        : `${grown}, ${childAges.length} ${childAges.length === 1 ? 'child' : 'children'}`;
}

/** "Room 1: 2 adults", one line per room of a set. */
function RoomLines({
    rooms,
}: {
    rooms: { adults: number; child_ages: number[] }[];
}) {
    return rooms.map((room, index) => (
        <p key={index} className="text-sm text-muted-foreground">
            Room {index + 1}: {party(room.adults, room.child_ages)}
        </p>
    ));
}

type SentRequest = {
    sent: boolean;
    type: string;
    details: string;
};

/** A tool's output, which the server sends as a JSON string. Null when it is not there yet or is not JSON. */
export function toolOutput<T>(output: unknown): T | null {
    if (typeof output !== 'string') {
        return output && typeof output === 'object' ? (output as T) : null;
    }

    try {
        return JSON.parse(output) as T;
    } catch {
        return null;
    }
}

function money(amount: string, currency: string): string {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
    }).format(Number(amount));
}

const shortDate = (date: string) =>
    new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    });

/**
 * The rooms `CheckRoomsAndPrices` found, drawn from its output so the price on screen always comes from the server, not from
 * the model's words. Choose sends the room as the guest's next message. When no single room fits, it draws the room sets
 * instead: one card per set, with who sleeps where and a row per plan.
 */
export function RoomOptionsCard({
    output,
    disabled,
    onChoose,
}: {
    output: unknown;
    disabled: boolean;
    onChoose: (text: string) => void;
}) {
    const data = toolOutput<Rooms>(output);

    if (!data) {
        return null;
    }

    const stay = `${data.nights} ${data.nights === 1 ? 'night' : 'nights'}`;

    if (data.rooms.length === 0) {
        return (data.room_sets ?? []).length === 0 ? null : (
            <div className="flex flex-col gap-2">
                {data.room_sets?.map((set) => (
                    <section
                        key={set.room_type_ids.join('-')}
                        aria-label={set.name}
                        className="rounded-xl border bg-card"
                    >
                        <div className="p-3">
                            <p className="font-medium text-pretty">
                                {set.name}
                            </p>
                            <RoomLines rooms={set.rooms} />
                        </div>
                        <ul className="flex flex-col divide-y border-t">
                            {set.plans.map((plan) => (
                                <li
                                    key={plan.rate_plan_id}
                                    className="flex items-center gap-3 p-3"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="flex flex-wrap items-center gap-2 font-medium text-pretty">
                                            {plan.plan}
                                            {plan.current_choice && (
                                                <Badge variant="secondary">
                                                    Your choice
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {stay}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="font-medium tabular-nums">
                                            {money(plan.total, plan.currency)}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            in total
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={disabled}
                                        focusableWhenDisabled
                                        onClick={() =>
                                            onChoose(
                                                `${set.name}, ${plan.plan}, please`,
                                            )
                                        }
                                    >
                                        Choose
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        );
    }

    return (
        <ul className="flex flex-col divide-y rounded-xl border bg-card">
            {data.rooms.map((room) => (
                <li
                    key={`${room.room_type_id}-${room.rate_plan_id}`}
                    className="flex items-center gap-3 p-3"
                >
                    <div className="min-w-0 flex-1">
                        <p className="flex flex-wrap items-center gap-2 font-medium text-pretty">
                            {room.room}
                            {room.current_choice && (
                                <Badge variant="secondary">Your choice</Badge>
                            )}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {room.plan} · {stay}
                        </p>
                    </div>
                    <p className="font-medium tabular-nums">
                        {money(room.total, room.currency)}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={disabled}
                        focusableWhenDisabled
                        onClick={() =>
                            onChoose(`${room.room}, ${room.plan}, please`)
                        }
                    >
                        Choose
                    </Button>
                </li>
            ))}
        </ul>
    );
}

/** The quote link `SendQuoteLink` made, drawn from its output. Nothing is booked until the guest books on the page. */
export function QuoteLinkCard({ output }: { output: unknown }) {
    const quote = toolOutput<Quote>(output);

    if (!quote?.sent) {
        return null;
    }

    const isSet = (quote.rooms ?? []).length > 1;

    return (
        <section
            aria-label="Your quote"
            className="flex flex-col gap-3 rounded-xl border bg-card p-4"
        >
            <div className="flex items-start gap-3">
                <BedDouble
                    className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                    aria-hidden
                />
                <div className="min-w-0 flex-1">
                    <p className="font-medium text-pretty">{quote.room}</p>
                    <p className="text-sm text-muted-foreground">
                        {quote.plan}
                    </p>
                    {isSet && <RoomLines rooms={quote.rooms ?? []} />}
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {shortDate(quote.arrival_date)} to{' '}
                        {shortDate(quote.departure_date)}
                        {isSet ? ', ' : ' · '}
                        {party(quote.adults, quote.child_ages)}
                    </p>
                </div>
                <p className="font-medium tabular-nums">
                    {money(quote.total, quote.currency)}
                </p>
            </div>
            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                <Clock className="size-4" aria-hidden />
                You pay the whole stay when you book. The link works for 24
                hours.
            </p>
            <Link href={quote.url} className={buttonVariants()}>
                Open quote
                <ExternalLink data-icon="inline-end" />
            </Link>
        </section>
    );
}

/**
 * The request `MakeGuestRequest` sent for the guest's stay, drawn from its output. With `requestsUrl` (the stay page), it
 * links to the stay's requests.
 */
export function GuestRequestCard({
    output,
    requestsUrl,
}: {
    output: unknown;
    requestsUrl?: string;
}) {
    const request = toolOutput<SentRequest>(output);

    if (!request?.sent) {
        return null;
    }

    return (
        <section
            aria-label="Request sent"
            className="flex flex-col gap-3 rounded-xl border bg-card p-4"
        >
            <div className="flex items-start gap-3">
                <CircleCheck
                    className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                    aria-hidden
                />
                <div className="min-w-0 flex-1">
                    <p className="font-medium">Request sent</p>
                    <p className="text-sm text-muted-foreground">
                        {request.type}
                    </p>
                    <p className="text-sm text-pretty">{request.details}</p>
                </div>
            </div>
            {requestsUrl && (
                <Link
                    href={requestsUrl}
                    className={buttonVariants({ variant: 'outline' })}
                >
                    View my requests
                </Link>
            )}
        </section>
    );
}
