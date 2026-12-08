import { ListTodo, Users } from 'lucide-react';
import { DateText } from '@/components/pms/date-text';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

/**
 * The **To do | Everyone** switch of the Arrivals and Departures tabs, with the business date it shows. To do lists the
 * units still to check in or out; Everyone lists every unit arriving or departing on the date, like the Arrivals and
 * Departures reports. The mode is a filter in the URL (`filter[movement]=all`), so it reloads the list and the counts.
 */
export function MovementMode({
    departures,
    everyone,
    date,
    onChange,
}: {
    /** True on the Departures tab, false on Arrivals. */
    departures: boolean;
    everyone: boolean;
    /** The business date. */
    date: string;
    onChange: (everyone: boolean) => void;
}) {
    const intro = everyone
        ? departures
            ? 'Departing on '
            : 'Arriving on '
        : departures
          ? 'Still to check out on '
          : 'Still to check in on ';

    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <ToggleGroup
                variant="outline"
                size="sm"
                spacing={0}
                aria-label={departures ? 'Departures' : 'Arrivals'}
                value={[everyone ? 'everyone' : 'todo']}
                onValueChange={(values) => {
                    const next = values[0];

                    if (next === 'todo' || next === 'everyone') {
                        onChange(next === 'everyone');
                    }
                }}
            >
                <ToggleGroupItem value="todo">
                    <ListTodo aria-hidden />
                    To do
                </ToggleGroupItem>
                <ToggleGroupItem value="everyone">
                    <Users aria-hidden />
                    Everyone
                </ToggleGroupItem>
            </ToggleGroup>
            <p className="text-sm text-muted-foreground">
                {intro}
                <DateText date={date} />.
            </p>
        </div>
    );
}
