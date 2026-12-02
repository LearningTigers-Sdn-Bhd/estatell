import { ChevronDown, Pencil } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    HoverCard,
    HoverCardContent,
    HoverCardTrigger,
} from '@/components/ui/hover-card';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { dayLabel } from './stay-places';

type Day = App.Data.StayView.DateRateData;

/** The price without trailing zeros when it is whole, and with the currency's decimals when it is not. */
export function formatNightly(
    amount: string,
    currency: App.Data.Property.CurrencyData | null,
): string {
    const value = Number(amount);
    const decimals = currency?.decimals ?? 2;

    return new Intl.NumberFormat(undefined, {
        minimumFractionDigits: Number.isInteger(value) ? 0 : decimals,
        maximumFractionDigits: decimals,
    }).format(value);
}

/** The label of the rate row: what the prices are, in which currency, and for which room type and plan. */
export function NightlyRateLabel({
    currencyCode,
    roomTypeName,
    planName,
}: {
    currencyCode: string | null;
    roomTypeName: string;
    planName: string | null;
}) {
    return (
        <span className="flex min-w-0 flex-col">
            <span className="truncate text-xs font-semibold tracking-wide text-grid-header-foreground uppercase">
                Nightly rate{currencyCode ? ` · ${currencyCode}` : ''}
            </span>
            <span className="truncate text-xs text-grid-muted-foreground">
                {roomTypeName}
                {planName ? ` · ${planName}` : ''}
            </span>
        </span>
    );
}

/**
 * The rate plan menu in the date header's corner, while prices show: "Prices from" over the plan name. Picking a plan
 * changes the same choice as **Prices from** in Settings, so it makes no request.
 */
export function RatePlanMenu({
    plans,
    ratePlanId,
    currencyCode,
    onRatePlanChange,
}: {
    plans: { id: number; name: string }[];
    ratePlanId: number | null;
    currencyCode: string | null;
    onRatePlanChange: (ratePlanId: number) => void;
}) {
    const current = plans.find((plan) => plan.id === ratePlanId);

    return (
        <span className="flex min-w-0 flex-col items-start">
            <span className="truncate text-xs font-semibold tracking-wide text-grid-header-foreground uppercase">
                Prices from{currencyCode ? ` · ${currencyCode}` : ''}
            </span>
            <DropdownMenu>
                <DropdownMenuTrigger
                    aria-label={`Prices from ${current?.name ?? ''}. Change the rate plan`}
                    className={cn(
                        buttonVariants({ variant: 'ghost', size: 'xs' }),
                        '-ml-2 max-w-full',
                    )}
                >
                    <span className="truncate">{current?.name}</span>
                    <ChevronDown data-icon="inline-end" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="w-56">
                    <DropdownMenuRadioGroup
                        value={String(ratePlanId)}
                        onValueChange={(value) =>
                            onRatePlanChange(Number(value))
                        }
                    >
                        {plans.map((plan) => (
                            <DropdownMenuRadioItem
                                key={plan.id}
                                value={String(plan.id)}
                            >
                                {plan.name}
                            </DropdownMenuRadioItem>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
        </span>
    );
}

/** The rate row when several room types are on screen: one price would not be right for every room. */
export function NightlyRateHint({
    onGroupByRoomType,
}: {
    onGroupByRoomType?: () => void;
}) {
    return (
        <span className="flex min-w-0 flex-col items-start">
            <span className="truncate text-xs text-grid-muted-foreground">
                Group by Room type to see and edit rates.
            </span>
            {onGroupByRoomType && (
                <Button
                    type="button"
                    variant="link"
                    size="xs"
                    className="h-auto px-0"
                    onClick={onGroupByRoomType}
                >
                    Group by Room type
                </Button>
            )}
        </span>
    );
}

/** One night's price. A night with no price shows a dash, and a stop sell night is struck through. */
export function NightlyRateCell({
    day,
    currency,
}: {
    day: Day | undefined;
    currency: App.Data.Property.CurrencyData | null;
}) {
    if (!day || day.amount === null) {
        return (
            <div className="flex h-full items-center justify-center text-sm text-grid-muted-foreground">
                <span aria-hidden>–</span>
                <span className="sr-only">No price</span>
            </div>
        );
    }

    return (
        <div
            className={cn(
                'flex h-full items-center justify-center text-sm font-medium tabular-nums',
                day.closed && 'text-grid-muted-foreground line-through',
            )}
        >
            {formatNightly(day.amount, currency)}
            {day.closed && <span className="sr-only"> (stop sell)</span>}
        </div>
    );
}

/**
 * Hover on a price to see every rate plan of the room type for that night, not only the chosen plan. The chosen
 * plan is marked, a night with no price shows a dash and a stop sell night is struck through. With `onEdit`, the price
 * is a button that opens its edit sheet, with a pencil on hover.
 */
export function NightlyRateHoverCard({
    roomTypeName,
    date,
    plans,
    chosenPlanId,
    currency,
    onEdit,
    children,
}: {
    roomTypeName: string;
    date: string;
    plans: { id: number; name: string; day: Day | undefined }[];
    chosenPlanId: number | null;
    currency: App.Data.Property.CurrencyData | null;
    /** Opens the edit sheet of the chosen plan's price. Left out when prices cannot be edited. */
    onEdit?: () => void;
    children: ReactNode;
}) {
    return (
        <HoverCard>
            <HoverCardTrigger
                delay={200}
                render={
                    onEdit ? (
                        <button
                            type="button"
                            aria-label={`Edit the rate of ${roomTypeName} on ${dayLabel(date)}`}
                            className="group/rate relative h-full w-full cursor-pointer outline-none hover:bg-grid-hover focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                            onClick={onEdit}
                        />
                    ) : (
                        <div className="h-full w-full cursor-default" />
                    )
                }
            >
                {children}
                {onEdit && (
                    <Pencil
                        aria-hidden
                        className="absolute top-1 right-1 size-3 text-grid-muted-foreground opacity-0 group-hover/rate:opacity-100 group-focus-visible/rate:opacity-100"
                    />
                )}
            </HoverCardTrigger>
            <HoverCardContent className="flex w-60 flex-col gap-2">
                <div className="flex flex-col">
                    <span className="text-sm font-medium">{roomTypeName}</span>
                    <span className="text-xs text-muted-foreground">
                        {dayLabel(date)}
                        {currency ? ` · ${currency.code}` : ''}
                    </span>
                </div>
                <ul className="flex flex-col gap-1 text-sm tabular-nums">
                    {plans.map((plan) => (
                        <li
                            key={plan.id}
                            className="flex items-center justify-between gap-3"
                        >
                            <span
                                className={cn(
                                    'truncate',
                                    plan.id === chosenPlanId && 'font-medium',
                                )}
                            >
                                {plan.name}
                            </span>
                            <span
                                className={cn(
                                    plan.day?.closed &&
                                        'text-muted-foreground line-through',
                                )}
                            >
                                {plan.day?.amount
                                    ? formatNightly(plan.day.amount, currency)
                                    : '–'}
                                {plan.day?.closed && (
                                    <span className="sr-only">
                                        {' '}
                                        (stop sell)
                                    </span>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            </HoverCardContent>
        </HoverCard>
    );
}
