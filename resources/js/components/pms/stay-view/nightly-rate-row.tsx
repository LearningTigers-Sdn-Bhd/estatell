import { ChevronDown, Link2, Pencil } from 'lucide-react';
import { cloneElement, useRef, useState } from 'react';
import type { PointerEvent, ReactElement, ReactNode } from 'react';
import {
    HoverCard,
    HoverCardContent,
    HoverCardTrigger,
} from '@/components/ui/hover-card';
import { Badge } from '@/components/ui/badge';
import { buttonVariants } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { PlanFollows, PlanOnDate } from './nightly-rate';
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

/** The look of the plan menu's trigger: an outline button in the grid's colours. */
const PLAN_TRIGGER = cn(
    buttonVariants({ variant: 'outline', size: 'sm' }),
    'max-w-full border-grid-line bg-grid-surface text-grid-foreground hover:bg-grid-hover aria-expanded:bg-grid-hover',
);

/** "Room Only", or "3 plans" when several are picked. */
export function planMenuLabel(
    plans: { id: number; name: string }[],
    ratePlanIds: number[],
): string {
    return ratePlanIds.length === 1
        ? (plans.find((plan) => plan.id === ratePlanIds[0])?.name ?? '')
        : `${ratePlanIds.length} plans`;
}

/**
 * The rate plan menu in the date header's corner, while rates show: "Rate plans: Room Only" or "Rate plans: 3 plans".
 * A searchable list where each plan is picked or unpicked; the last picked plan stays. It changes the same choice as
 * **Rate plans** in Settings, so it makes no request. With `disabledReason`, the trigger is disabled and a tooltip
 * says why: several room types are on screen, so no one price is right.
 */
export function RatePlanMenu({
    plans,
    ratePlanIds,
    currencyCode,
    onTogglePlan,
    disabledReason,
}: {
    plans: { id: number; name: string }[];
    ratePlanIds: number[];
    currencyCode: string | null;
    onTogglePlan: (ratePlanId: number) => void;
    disabledReason?: string;
}) {
    const current = planMenuLabel(plans, ratePlanIds);
    const label = (
        <>
            <span className="text-grid-muted-foreground max-lg:hidden">
                Rate plans:
            </span>
            <span className="truncate">{current}</span>
            <ChevronDown data-icon="inline-end" />
        </>
    );

    if (disabledReason) {
        return (
            <Tooltip>
                <TooltipTrigger
                    render={
                        <button
                            type="button"
                            aria-disabled
                            className={cn(
                                PLAN_TRIGGER,
                                'cursor-not-allowed opacity-50 hover:bg-grid-surface',
                            )}
                        />
                    }
                    aria-label={`Rate plans: ${current}. ${disabledReason}`}
                >
                    {label}
                </TooltipTrigger>
                <TooltipContent className="max-w-56">
                    {disabledReason}
                </TooltipContent>
            </Tooltip>
        );
    }

    return (
        <Popover>
            <PopoverTrigger
                aria-label={`Rate plans: ${current}. Change the rate plans`}
                className={PLAN_TRIGGER}
            >
                {label}
            </PopoverTrigger>
            <PopoverContent align="start" className="w-64 p-0">
                <Command>
                    <CommandInput placeholder="Search rate plans" />
                    <CommandList>
                        <CommandEmpty>No matching rate plans.</CommandEmpty>
                        <CommandGroup
                            heading={`Show prices of${currencyCode ? ` · ${currencyCode}` : ''}`}
                        >
                            {plans.map((plan) => (
                                <CommandItem
                                    key={plan.id}
                                    value={`${plan.name} ${plan.id}`}
                                    data-checked={ratePlanIds.includes(plan.id)}
                                    aria-checked={ratePlanIds.includes(plan.id)}
                                    onSelect={() => onTogglePlan(plan.id)}
                                >
                                    {plan.name}
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}

/** The label of one plan's row of prices, under its room type heading. */
export function RatePlanRowLabel({
    ratePlanName,
    roomTypeName,
    derived,
    currencyCode,
}: {
    ratePlanName: string;
    roomTypeName: string;
    derived: boolean;
    currencyCode: string | null;
}) {
    return (
        <span className="flex min-w-0 items-center gap-1.5 pl-4">
            <span className="flex min-w-0 flex-col">
                <span className="truncate text-sm font-medium text-grid-foreground">
                    {ratePlanName}
                </span>
                <span className="truncate text-xs text-grid-muted-foreground">
                    {roomTypeName}
                    {currencyCode ? ` · ${currencyCode}` : ''}
                </span>
            </span>
            {derived && (
                <Link2
                    aria-label="Follows another plan"
                    className="size-3.5 shrink-0 text-grid-muted-foreground"
                />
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
            {formatNightly(day.dynamicAmount ?? day.amount, currency)}
            {day.closed && <span className="sr-only"> (stop sell)</span>}
        </div>
    );
}

/**
 * Hover on a price to see every rate plan of the room type for that night, not only the chosen plan. The chosen
 * plan is marked, a night with no price shows a dash and a stop sell night is struck through. With `onEdit`, the price
 * is a button that opens its edit sheet, with a pencil on hover. With `onEditPlan`, each plan in the card is a button
 * too, and a derived plan shows a link icon: its price follows another plan.
 *
 * With `pick`, a mouse press on the price starts a pick of nights along the row and holds the pointer, so the drag
 * keeps reporting here, and the release ends it: the pick opens the sheet, so the click after it does nothing. A
 * keyboard Enter, a touch or a pen tap still opens one night with `onEdit`. The card stays closed during a pick.
 */
export function NightlyRateHoverCard({
    roomTypeName,
    date,
    plans,
    chosenPlanId,
    currency,
    onEdit,
    onEditPlan,
    pick,
    children,
}: {
    roomTypeName: string;
    date: string;
    plans: PlanOnDate[];
    chosenPlanId: number | null;
    currency: App.Data.Property.CurrencyData | null;
    /** Opens the edit sheet of the chosen plan's price. Left out when prices cannot be edited. */
    onEdit?: () => void;
    /** Opens the edit sheet of one plan's price, from its row in the card. Left out when prices cannot be edited. */
    onEditPlan?: (ratePlanId: number) => void;
    /** A pick of nights by dragging along the row. Left out when prices cannot be edited. */
    pick?: {
        /** A pick is going on, here or in another cell of the row. */
        active: boolean;
        onPress: (event: PointerEvent<HTMLButtonElement>) => void;
        onMove: (event: PointerEvent<HTMLButtonElement>) => void;
        onRelease: (event: PointerEvent<HTMLButtonElement>) => void;
        onCancel: () => void;
    };
    children: ReactNode;
}) {
    const pressedByMouse = useRef(false);
    const [open, setOpen] = useState(false);
    const picking = pick?.active ?? false;

    return (
        // A new card when the trigger turns into a button or back: Base UI keeps the trigger element it first saw, so
        // swapping it in place (Edit rates turned on or off) leaves the card with no hover.
        <HoverCard
            key={onEdit ? 'edit' : 'view'}
            open={open && !picking}
            onOpenChange={(next) => setOpen(next && !picking)}
        >
            <HoverCardTrigger
                delay={200}
                render={
                    onEdit ? (
                        <button
                            type="button"
                            aria-label={`Edit the rate of ${roomTypeName} on ${dayLabel(date)}`}
                            className="group/rate relative h-full w-full cursor-pointer outline-none select-none hover:bg-grid-hover focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                            onPointerDown={(event) => {
                                if (
                                    !pick ||
                                    event.pointerType !== 'mouse' ||
                                    event.button !== 0
                                ) {
                                    return;
                                }

                                event.preventDefault();
                                event.currentTarget.setPointerCapture(
                                    event.pointerId,
                                );
                                pressedByMouse.current = true;
                                setOpen(false);
                                pick.onPress(event);
                            }}
                            onPointerMove={(event) =>
                                pressedByMouse.current && pick?.onMove(event)
                            }
                            onPointerUp={(event) =>
                                pressedByMouse.current && pick?.onRelease(event)
                            }
                            onPointerCancel={() => {
                                pressedByMouse.current = false;
                                pick?.onCancel();
                            }}
                            onClick={() => {
                                if (pressedByMouse.current) {
                                    pressedByMouse.current = false;

                                    return;
                                }

                                onEdit();
                            }}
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
            <HoverCardContent className="flex w-64 flex-col gap-2 p-2">
                <div className="flex flex-col px-2 pt-1">
                    <span className="text-sm font-medium">{roomTypeName}</span>
                    <span className="text-xs text-muted-foreground">
                        {dayLabel(date)}
                        {currency ? ` · ${currency.code}` : ''}
                    </span>
                </div>
                <ul className="flex flex-col text-sm tabular-nums">
                    {plans.map((plan) => {
                        const chosen = plan.id === chosenPlanId;
                        const follows = plan.follows
                            ? followsText(plan.follows, currency)
                            : null;
                        const price = (
                            <PlanPrice
                                plan={plan}
                                chosen={chosen}
                                currency={currency}
                            />
                        );
                        const row = onEditPlan ? (
                            <button
                                type="button"
                                aria-label={`Edit the ${plan.name} rate of ${roomTypeName} on ${dayLabel(date)}${follows ? `. ${follows}` : ''}`}
                                className="group/plan flex h-8 w-full cursor-pointer items-center gap-2 rounded-md px-2 text-left outline-none hover:bg-muted focus-visible:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50"
                                onClick={() => onEditPlan(plan.id)}
                            />
                        ) : (
                            <span className="flex h-7 items-center gap-2 rounded-md px-2" />
                        );
                        const pencil = onEditPlan && (
                            <Pencil
                                aria-hidden
                                className="size-3.5 shrink-0 text-muted-foreground opacity-0 group-hover/plan:opacity-100 group-focus-visible/plan:opacity-100"
                            />
                        );

                        return (
                            <li key={plan.id}>
                                {follows ? (
                                    <Tooltip>
                                        <TooltipTrigger
                                            render={row}
                                            delay={200}
                                        >
                                            {price}
                                            {pencil}
                                        </TooltipTrigger>
                                        <TooltipContent side="right">
                                            {follows}
                                        </TooltipContent>
                                    </Tooltip>
                                ) : (
                                    cloneRow(row, price, pencil)
                                )}
                            </li>
                        );
                    })}
                </ul>
                {onEditPlan && (
                    <p className="border-t px-2 pt-2 pb-1 text-xs text-muted-foreground">
                        Click a plan to edit its rate.
                    </p>
                )}
            </HoverCardContent>
        </HoverCard>
    );
}

/** The row element with its content: a button or a plain line. */
function cloneRow(row: ReactElement, ...children: ReactNode[]) {
    return cloneElement(row, undefined, ...children);
}

/** "Follows Half Board: 350 −10%": the followed plan, its price that night, and the change. */
export function followsText(
    follows: PlanFollows,
    currency: App.Data.Property.CurrencyData | null,
): string {
    const parts = [`Follows ${follows.name}`];

    if (follows.amount !== null) {
        parts[0] += `: ${formatNightly(follows.amount, currency)}`;
    }

    if (follows.value !== null && follows.derivation !== null) {
        const value = Number(follows.value);
        const size = Math.abs(value);
        const sign = value < 0 ? '−' : '+';

        parts.push(
            follows.derivation === 'percent'
                ? `${sign}${Number.isInteger(size) ? size : size.toFixed(2)}%`
                : `${sign}${formatNightly(String(size), currency)}`,
        );
    }

    return parts.join(' ');
}

/**
 * One plan's name and price in the hover card. The plan the rate row shows has a Current badge, and a derived plan has a link
 * icon after its name: its price follows another plan.
 */
function PlanPrice({
    plan,
    chosen,
    currency,
}: {
    plan: { name: string; derived: boolean; day: Day | undefined };
    chosen: boolean;
    currency: App.Data.Property.CurrencyData | null;
}) {
    return (
        <>
            <span className="flex min-w-0 flex-1 items-center gap-1.5">
                <span className={cn('truncate', chosen && 'font-medium')}>
                    {plan.name}
                </span>
                {chosen && <Badge variant="secondary">Current</Badge>}
                {plan.derived && (
                    <Link2
                        aria-label="Follows another plan"
                        className="size-3.5 shrink-0 text-muted-foreground"
                    />
                )}
            </span>
            <span
                className={cn(
                    'shrink-0 text-right',
                    chosen && 'font-medium',
                    plan.day?.closed && 'text-muted-foreground line-through',
                )}
            >
                {plan.day?.amount
                    ? formatNightly(
                          plan.day.dynamicAmount ?? plan.day.amount,
                          currency,
                      )
                    : '–'}
                {plan.day?.closed && (
                    <span className="sr-only"> (stop sell)</span>
                )}
            </span>
        </>
    );
}
