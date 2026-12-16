import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useIsMobile } from '@/hooks/use-mobile';
import { addDays, nightsBetween } from './booking-lines';

/** Parse `2026-09-12` as a local date so it never shifts a day. */
function toDate(value: string): Date | undefined {
    if (!value) {
        return undefined;
    }

    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function toValue(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

function label(value: string): string {
    return (toDate(value) as Date).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
    });
}

/**
 * The dates of one trip stay in one calendar: click the arrival, then the departure. A night in `soldOut` is struck
 * through: it cannot start a stay, and a stay cannot run across it (its morning can still be the departure). With
 * `fixedNights` (a package), the arrival sets the departure. `onMonthsShown` says which month is in view, so the page
 * can load that month's availability. Display only: the server checks every night again on save.
 */
export function StayRangePicker({
    arrival,
    departure,
    min,
    soldOut,
    fixedNights,
    invalid = false,
    onChange,
    onMonthShown,
    'aria-label': ariaLabel,
}: {
    arrival: string;
    departure: string;
    min: string;
    /** The `Y-m-d` nights with nothing free for this stay's room type at its lodge. */
    soldOut: Set<string>;
    fixedNights: number | null;
    invalid?: boolean;
    onChange: (arrival: string, departure: string) => void;
    onMonthShown?: (month: string) => void;
    'aria-label'?: string;
}) {
    const isMobile = useIsMobile();
    const [open, setOpen] = useState(false);
    const [start, setStart] = useState<string | null>(null);
    const nights = nightsBetween(arrival, departure);
    const soldOutDates = [...soldOut].map((night) => toDate(night) as Date);
    // While picking the departure, nothing past the first sold-out night after the arrival can be picked.
    const firstBlocked =
        start === null
            ? undefined
            : [...soldOut]
                  .filter((night) => night > start)
                  .sort()
                  .at(0);
    const disabled = [
        { before: toDate(min) as Date },
        ...(start === null
            ? soldOutDates
            : [
                  { before: toDate(addDays(start, 1)) as Date },
                  ...(firstBlocked
                      ? [{ after: toDate(firstBlocked) as Date }]
                      : []),
              ]),
    ];

    const pick = (day: Date) => {
        const value = toValue(day);

        if (start === null) {
            if (fixedNights !== null && fixedNights > 0) {
                onChange(value, addDays(value, fixedNights));
                setOpen(false);

                return;
            }

            setStart(value);

            return;
        }

        onChange(start, value);
        setStart(null);
        setOpen(false);
    };

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setStart(null);
            }}
        >
            <PopoverTrigger
                render={
                    <Button
                        type="button"
                        variant="outline"
                        className="w-60 justify-start font-normal"
                        aria-label={ariaLabel}
                        aria-invalid={invalid}
                    />
                }
            >
                <CalendarDays data-icon="inline-start" />
                {arrival && departure ? (
                    <span className="tabular-nums">
                        {label(arrival)} → {label(departure)}
                        <span className="text-muted-foreground">
                            {' '}
                            · {nights} {nights === 1 ? 'night' : 'nights'}
                        </span>
                    </span>
                ) : (
                    <span className="text-muted-foreground">Pick dates</span>
                )}
            </PopoverTrigger>
            <PopoverContent className="w-auto" align="start">
                <p className="text-sm text-muted-foreground">
                    {start === null
                        ? fixedNights
                            ? `Pick the arrival. The package is ${fixedNights} ${fixedNights === 1 ? 'night' : 'nights'}.`
                            : 'Pick the arrival.'
                        : `Arrival ${label(start)}. Pick the departure.`}
                </p>
                <Calendar
                    mode="range"
                    selected={
                        start !== null
                            ? { from: toDate(start), to: undefined }
                            : { from: toDate(arrival), to: toDate(departure) }
                    }
                    onSelect={(_, day) => pick(day)}
                    defaultMonth={toDate(arrival) ?? toDate(min)}
                    onMonthChange={(month) => onMonthShown?.(toValue(month))}
                    disabled={disabled}
                    modifiers={{ soldOut: soldOutDates }}
                    modifiersClassNames={{
                        soldOut: 'line-through text-muted-foreground',
                    }}
                    numberOfMonths={isMobile ? 1 : 2}
                />
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <span className="line-through">12</span> Sold out
                </p>
            </PopoverContent>
        </Popover>
    );
}
