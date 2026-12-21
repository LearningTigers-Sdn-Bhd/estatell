import { useForm } from '@inertiajs/react';
import { Percent, Plus } from 'lucide-react';
import { useState } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { DateText } from '@/components/pms/date-text';
import { FormOverlay } from '@/components/pms/form-overlay';
import { StatusBadge } from '@/components/pms/status-badge';
import { today } from '@/components/pms/commissions/today';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Price = App.Data.Commissions.ChannelManagerPriceData;
type Summary = App.Data.Commissions.ChannelManagerOnlySummaryData;

function amount(value: string): string {
    return Number(value).toLocaleString('en-GB', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

/** The price in one line, leaving out the parts that are zero, for example "MYR 99.00 a month for 10 rooms, then MYR 10.00 a room · 2% of OTA bookings". */
export function priceText(price: Price, currency: string): string {
    const parts = [];

    if (Number(price.monthlyFee) > 0 || price.includedRooms !== null) {
        parts.push(
            `${currency} ${amount(price.monthlyFee)} a month${price.includedRooms === null ? '' : ` for ${price.includedRooms} rooms`}`,
        );
    }

    if (Number(price.extraRoomFee) > 0 && price.includedRooms !== null) {
        parts.push(
            `then ${currency} ${amount(price.extraRoomFee)} a room a month`,
        );
    }

    if (Number(price.bookingPercent) > 0) {
        parts.push(`${Number(price.bookingPercent)}% of OTA bookings`);
    }

    return parts.length === 0 ? 'Free' : parts.join(' · ');
}

type FormProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    url: string;
    currency: string;
    title: string;
    start?: Price | null;
};

function PriceForm({
    open,
    onOpenChange,
    url,
    currency,
    title,
    start,
}: FormProps) {
    const form = useForm({
        monthly_fee: start ? String(Number(start.monthlyFee)) : '',
        included_rooms:
            start?.includedRooms == null ? '' : String(start.includedRooms),
        extra_room_fee: start ? String(Number(start.extraRoomFee)) : '0',
        booking_percent: start ? String(Number(start.bookingPercent)) : '0',
        effective_from: '',
    });
    const { data, errors } = form;
    const number = (
        key: 'monthly_fee' | 'extra_room_fee' | 'booking_percent',
        label: string,
        description: string,
        suffix: 'currency' | 'percent',
    ) => (
        <Field data-invalid={!!errors[key]}>
            <FieldLabel htmlFor={key}>{label}</FieldLabel>
            <InputGroup>
                {suffix === 'currency' && (
                    <InputGroupAddon>{currency}</InputGroupAddon>
                )}
                <InputGroupInput
                    id={key}
                    inputMode="decimal"
                    value={data[key]}
                    onChange={(event) => form.setData(key, event.target.value)}
                    autoComplete="off"
                    aria-invalid={!!errors[key]}
                />
                {suffix === 'percent' && (
                    <InputGroupAddon align="inline-end">
                        <Percent aria-hidden />
                    </InputGroupAddon>
                )}
            </InputGroup>
            <FieldDescription>{description}</FieldDescription>
            <FieldError>{errors[key]}</FieldError>
        </Field>
    );

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description="Any part can be 0. The new price is charged from the month it starts in; charged months keep their price."
            errors={errors}
            onSubmit={() =>
                form.post(url, {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
            submitLabel="Save price"
            processing={form.processing}
        >
            {number(
                'monthly_fee',
                'Monthly fee',
                'Charged each month, cut to the days the property is charged.',
                'currency',
            )}
            <div className="grid grid-cols-2 gap-4">
                <Field data-invalid={!!errors.included_rooms}>
                    <FieldLabel htmlFor="included_rooms">
                        Rooms included
                    </FieldLabel>
                    <Input
                        id="included_rooms"
                        inputMode="numeric"
                        value={data.included_rooms}
                        onChange={(event) =>
                            form.setData('included_rooms', event.target.value)
                        }
                        placeholder="Every room"
                        autoComplete="off"
                        aria-invalid={!!errors.included_rooms}
                    />
                    <FieldDescription>Empty: no room limit.</FieldDescription>
                    <FieldError>{errors.included_rooms}</FieldError>
                </Field>
                {number(
                    'extra_room_fee',
                    'Each extra room',
                    'A month, for each room above the limit.',
                    'currency',
                )}
            </div>
            {number(
                'booking_percent',
                'Share of OTA bookings',
                'Of each OTA booking that checks out in the month, on the amount the OTA sent.',
                'percent',
            )}
            <Field data-invalid={!!errors.effective_from}>
                <FieldLabel htmlFor="effective_from">From</FieldLabel>
                <DatePicker
                    id="effective_from"
                    value={data.effective_from}
                    onChange={(value) => form.setData('effective_from', value)}
                    min={today()}
                    placeholder="e.g. 1 Jan 2027"
                    aria-invalid={!!errors.effective_from}
                />
                <FieldError>{errors.effective_from}</FieldError>
            </Field>
        </FormOverlay>
    );
}

export function ChannelManagerPriceDialog(props: FormProps) {
    return <PriceForm key={useFreshOnOpen(props.open)} {...props} />;
}

/** Every price of one scope, newest first. */
export function ChannelManagerPriceTable({
    prices,
    currency,
}: {
    prices: Price[];
    currency: string;
}) {
    return (
        <div className="overflow-auto rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Price</TableHead>
                        <TableHead>From</TableHead>
                        <TableHead>Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {prices.map((price) => (
                        <TableRow key={price.id}>
                            <TableCell className="whitespace-normal tabular-nums">
                                {priceText(price, currency)}
                            </TableCell>
                            <TableCell>
                                <DateText date={price.effectiveFrom} />
                            </TableCell>
                            <TableCell>
                                <StatusBadge status={price.status} />
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

/**
 * The platform default price of Channel Manager only, on the Commissions tab of platform settings. See
 * docs/30-commission-fees/07-channel-manager-only-price.md.
 */
export function PlatformChannelManagerPrices({
    prices,
    url,
}: {
    prices: Price[];
    url: string;
}) {
    const [changing, setChanging] = useState(false);
    const current =
        prices.find((price) => price.status.value === 'current') ?? null;

    return (
        <FieldSet>
            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 flex-col gap-1">
                    <FieldLegend>Channel Manager only price</FieldLegend>
                    <FieldDescription>
                        The default for properties that use only the Channel
                        Manager. A property can have its own price on its
                        Commissions tab.
                    </FieldDescription>
                </div>
                <Button
                    variant="outline"
                    className="shrink-0"
                    onClick={() => setChanging(true)}
                >
                    <Plus aria-hidden />
                    Change price
                </Button>
            </div>
            {prices.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No price yet. Channel Manager only properties are not
                    charged until one is set.
                </p>
            ) : (
                <ChannelManagerPriceTable prices={prices} currency="MYR" />
            )}
            <ChannelManagerPriceDialog
                open={changing}
                onOpenChange={setChanging}
                url={url}
                currency="MYR"
                title="Change the default price"
                start={current}
            />
        </FieldSet>
    );
}

/**
 * One property's Channel Manager only price on its admin Commissions tab: the price in force, this month's fee at
 * today's room count, and its own prices.
 */
export function PropertyChannelManagerPrice({
    summary,
    url,
}: {
    summary: Summary;
    url: string;
}) {
    const [changing, setChanging] = useState(false);

    return (
        <FieldSet>
            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 flex-col gap-1">
                    <FieldLegend>Channel Manager only price</FieldLegend>
                    <FieldDescription>
                        Charged on the 1st for the month before, while Channel
                        manager is charged below.
                    </FieldDescription>
                </div>
                <Button
                    variant="outline"
                    className="shrink-0"
                    onClick={() => setChanging(true)}
                >
                    <Plus aria-hidden />
                    Set own price
                </Button>
            </div>
            {summary.current === null ? (
                <p className="text-sm text-muted-foreground">
                    No price is set, so nothing is charged. Set a default in
                    Platform settings, or this property's own price.
                </p>
            ) : (
                <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                    <dt className="text-muted-foreground">Price today</dt>
                    <dd>
                        {priceText(summary.current, summary.currency)}{' '}
                        <span className="text-muted-foreground">
                            (
                            {summary.isOwn
                                ? "this property's own"
                                : 'platform default'}
                            )
                        </span>
                    </dd>
                    <dt className="text-muted-foreground">Rooms</dt>
                    <dd className="tabular-nums">
                        {summary.rooms}
                        {summary.extraRooms > 0 &&
                            `, ${summary.extraRooms} above the limit`}
                    </dd>
                    <dt className="text-muted-foreground">A full month</dt>
                    <dd className="tabular-nums">
                        {summary.currency} {amount(summary.monthlyFee ?? '0')}
                        {Number(summary.current.bookingPercent) > 0 &&
                            ` + ${Number(summary.current.bookingPercent)}% of OTA bookings`}
                    </dd>
                </dl>
            )}
            {summary.ownPrices.length > 0 && (
                <ChannelManagerPriceTable
                    prices={summary.ownPrices}
                    currency={summary.currency}
                />
            )}
            <ChannelManagerPriceDialog
                open={changing}
                onOpenChange={setChanging}
                url={url}
                currency={summary.currency}
                title="Set this property's price"
                start={summary.current}
            />
        </FieldSet>
    );
}
