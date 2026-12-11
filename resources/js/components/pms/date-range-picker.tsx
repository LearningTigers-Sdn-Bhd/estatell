import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { FilterMenu } from '@/components/pms/filter-menu';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useIsMobile } from '@/hooks/use-mobile';
import { presetDays } from '@/lib/date-presets';
import type { DateRangePreset } from '@/lib/date-presets';
import { cn } from '@/lib/utils';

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

function label(date: Date): string {
    return date.toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

type Props = {
    /** First date, `Y-m-d` or empty. */
    from: string;
    /** Last date, `Y-m-d` or empty. Both dates are included. */
    to: string;
    onChange: (from: string, to: string) => void;
    /** Earliest date that can be picked, `Y-m-d`. */
    min?: string;
    /** Keep `from` fixed and pick only the last date, for example on a block that has started. */
    fromLocked?: boolean;
    /** Months shown side by side. Two falls back to one on a phone. */
    months?: 1 | 2;
    /**
     * Allow a range with a first date and no end. The first click sets the first date and keeps the calendar open
     * for an end date. `to` is an empty string while the range is open.
     */
    openEnded?: boolean;
    /** Adds an action under the calendar that clears the range, for example "All dates". */
    onClear?: () => void;
    clearLabel?: string;
    /** Longest range, counting both ends. */
    maxDays?: number;
    /** First day of the calendar week: 0 is Sunday (the default), 1 is Monday. */
    weekStartsOn?: 0 | 1;
    /**
     * Quick dates shown in a Select before the trigger, for example from `reportDatePresets()`. A preset longer than `maxDays`
     * is left out.
     */
    presets?: DateRangePreset[];
    /** Shows the quick dates as a menu whose button reads "{presetsLabel}: {picked}", for a row of filter menus, in place of the Select. */
    presetsLabel?: string;
    /** Unit shown after the count, for example "night". */
    unit?: string;
    placeholder?: string;
    /** Width of the trigger. Full width when left out. */
    className?: string;
    id?: string;
    'aria-invalid'?: boolean;
};

/**
 * Pick a first and last date (both included) from one calendar popover.
 */
/** The Select value when the dates match no preset. */
const CUSTOM = 'custom';

export function DateRangePicker({
    from,
    to,
    onChange,
    min,
    fromLocked = false,
    openEnded = false,
    onClear,
    clearLabel = 'Clear dates',
    maxDays,
    weekStartsOn,
    presets,
    presetsLabel,
    months = 1,
    unit = 'day',
    placeholder = 'Pick dates',
    className,
    id,
    ...props
}: Props) {
    const [open, setOpen] = useState(false);
    const isMobile = useIsMobile();
    const [picking, setPicking] = useState(false);
    const [hovered, setHovered] = useState<Date>();
    const [anchor, setAnchor] = useState<Date>();
    const fromDate = toDate(from);
    const toDateValue = toDate(to);
    const minDate = toDate(min ?? '');
    const earliest =
        fromLocked && fromDate && (!minDate || fromDate > minDate)
            ? fromDate
            : minDate;
    const count =
        fromDate && toDateValue
            ? Math.round(
                  (toDateValue.getTime() - fromDate.getTime()) / 86_400_000,
              ) + 1
            : 0;

    const changeOpen = (next: boolean) => {
        setOpen(next);
        setPicking(false);
        setHovered(undefined);
        setAnchor(undefined);
    };

    const select = (triggerDate: Date) => {
        setHovered(undefined);

        if (fromLocked) {
            onChange(from, toValue(triggerDate));
            changeOpen(false);

            return;
        }

        if (openEnded) {
            if (picking && anchor && triggerDate > anchor) {
                onChange(toValue(anchor), toValue(triggerDate));
                changeOpen(false);

                return;
            }

            setAnchor(triggerDate);
            setPicking(true);
            onChange(toValue(triggerDate), '');

            return;
        }

        // A second click on the first date confirms a one-day range.
        if (picking && fromDate && triggerDate >= fromDate) {
            onChange(from, toValue(triggerDate));
            changeOpen(false);

            return;
        }

        onChange(toValue(triggerDate), toValue(triggerDate));
        setPicking(true);
    };

    const shownPresets = (presets ?? []).filter(
        (preset) => !maxDays || presetDays(preset) <= maxDays,
    );

    const lastAllowed =
        maxDays && fromDate && (picking || fromLocked)
            ? new Date(
                  fromDate.getFullYear(),
                  fromDate.getMonth(),
                  fromDate.getDate() + maxDays - 1,
              )
            : undefined;
    const disabledDays = [
        ...(earliest ? [{ before: earliest }] : []),
        ...(lastAllowed ? [{ after: lastAllowed }] : []),
    ];
    const previewing = fromLocked || picking;
    const previewFrom = openEnded && anchor ? anchor : fromDate;
    const preview =
        previewing && previewFrom && hovered && hovered > previewFrom
            ? { from: previewFrom, to: hovered }
            : { from: fromDate, to: toDateValue };

    const presetItems = [
        ...shownPresets.map((preset) => ({
            value: preset.label,
            label: preset.label,
        })),
        { value: CUSTOM, label: 'Custom dates' },
    ];
    const activePreset =
        shownPresets.find((preset) => preset.from === from && preset.to === to)
            ?.label ?? CUSTOM;

    const picker = (
        <Popover open={open} onOpenChange={changeOpen}>
            <PopoverTrigger
                render={
                    <Button
                        id={id}
                        type="button"
                        variant="outline"
                        className={cn(
                            'justify-start font-normal',
                            className ?? 'w-full',
                        )}
                        aria-invalid={props['aria-invalid']}
                    />
                }
            >
                <CalendarDays data-icon="inline-start" />
                {openEnded && fromDate && !toDateValue ? (
                    <span className="tabular-nums">From {label(fromDate)}</span>
                ) : fromDate && toDateValue ? (
                    <span className="min-w-0 truncate tabular-nums">
                        {label(fromDate)} – {label(toDateValue)}
                        <span className="text-muted-foreground">
                            {' '}
                            · {count} {count === 1 ? unit : `${unit}s`}
                        </span>
                    </span>
                ) : (
                    <span className="text-muted-foreground">{placeholder}</span>
                )}
            </PopoverTrigger>
            <PopoverContent className="w-auto" align="start">
                <Calendar
                    mode="range"
                    weekStartsOn={weekStartsOn}
                    selected={preview}
                    onSelect={(_, day) => select(day)}
                    onDayMouseEnter={(day, modifiers) =>
                        setHovered(modifiers.disabled ? undefined : day)
                    }
                    onDayMouseLeave={() => setHovered(undefined)}
                    defaultMonth={fromDate ?? earliest}
                    disabled={disabledDays}
                    numberOfMonths={isMobile ? 1 : months}
                />
                {onClear && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="w-full"
                        onClick={() => {
                            onClear();
                            changeOpen(false);
                        }}
                    >
                        {clearLabel}
                    </Button>
                )}
            </PopoverContent>
        </Popover>
    );

    if (shownPresets.length === 0) {
        return picker;
    }

    const pickPreset = (value: string | null) => {
        const preset = shownPresets.find((item) => item.label === value);

        if (preset) {
            onChange(preset.from, preset.to);
        } else {
            changeOpen(true);
        }
    };

    // No box of its own: the menu and the calendar button are two items of the filter row around them.
    if (presetsLabel) {
        return (
            <div className="contents">
                <FilterMenu
                    label={presetsLabel}
                    options={presetItems}
                    value={activePreset}
                    onValueChange={pickPreset}
                />
                {picker}
            </div>
        );
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Select
                items={presetItems}
                value={activePreset}
                onValueChange={pickPreset}
            >
                <SelectTrigger className="w-40" aria-label="Quick dates">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectGroup>
                        {presetItems.map((item) => (
                            <SelectItem key={item.value} value={item.value}>
                                {item.label}
                            </SelectItem>
                        ))}
                    </SelectGroup>
                </SelectContent>
            </Select>
            {picker}
        </div>
    );
}
