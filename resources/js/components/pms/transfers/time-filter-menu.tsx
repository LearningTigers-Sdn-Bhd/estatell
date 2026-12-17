import { ChevronDown } from 'lucide-react';
import { FilterButtonText } from '@/components/pms/filter-menu';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { TIMES_OF_DAY } from '@/lib/transfer-filters';
import type { TimeOfDay, TransferFilters } from '@/lib/transfer-filters';

type TimeFilter = Pick<TransferFilters, 'times' | 'timeFrom' | 'timeTo'>;

/** What the Time button says: All, the one time of day, the custom range, or a count. */
function buttonText(value: TimeFilter): { value?: string; count?: number } {
    const range =
        value.timeFrom !== '' || value.timeTo !== ''
            ? `${value.timeFrom || 'Start'}–${value.timeTo || 'End'}`
            : null;
    const picked = value.times.length + (range === null ? 0 : 1);

    if (picked === 0) {
        return { value: 'All' };
    }

    if (picked > 1) {
        return { count: picked };
    }

    return {
        value:
            range ??
            TIMES_OF_DAY.find((time) => time.value === value.times[0])?.label,
    };
}

/**
 * The Time filter of the Transfers list: tick Morning, Afternoon or Evening, and or type a custom From and To. A trip
 * passes when its time is in a ticked time of day or in the range (`timeMatches`). Each change applies at once.
 * See docs/24-transportation/09-transfers-page.md#filters-and-sort.
 */
export function TimeFilterMenu({
    value,
    onChange,
}: {
    value: TimeFilter;
    onChange: (value: TimeFilter) => void;
}) {
    const toggle = (time: TimeOfDay, checked: boolean) =>
        onChange({
            ...value,
            times: TIMES_OF_DAY.map((item) => item.value).filter((item) =>
                item === time ? checked : value.times.includes(item),
            ),
        });

    return (
        <Popover>
            <PopoverTrigger
                render={
                    <Button
                        type="button"
                        variant="outline"
                        className="max-w-full justify-start"
                    />
                }
            >
                <FilterButtonText label="Time" {...buttonText(value)} />
                <ChevronDown data-icon="inline-end" className="ml-auto" />
            </PopoverTrigger>
            <PopoverContent align="start" className="w-80">
                <div className="flex flex-col gap-2">
                    {TIMES_OF_DAY.map((time) => (
                        <label
                            key={time.value}
                            className="flex items-center gap-2"
                        >
                            <Checkbox
                                checked={value.times.includes(time.value)}
                                onCheckedChange={(checked) =>
                                    toggle(time.value, checked)
                                }
                            />
                            {time.label}
                        </label>
                    ))}
                </div>
                <div className="grid grid-cols-2 gap-2 border-t pt-2.5">
                    <Field>
                        <FieldLabel htmlFor="time-filter-from">From</FieldLabel>
                        <Input
                            id="time-filter-from"
                            type="time"
                            value={value.timeFrom}
                            onChange={(event) =>
                                onChange({
                                    ...value,
                                    timeFrom: event.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field>
                        <FieldLabel htmlFor="time-filter-to">To</FieldLabel>
                        <Input
                            id="time-filter-to"
                            type="time"
                            value={value.timeTo}
                            onChange={(event) =>
                                onChange({
                                    ...value,
                                    timeTo: event.target.value,
                                })
                            }
                        />
                    </Field>
                </div>
            </PopoverContent>
        </Popover>
    );
}
