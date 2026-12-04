import { useState } from 'react';
import { useIsMobile } from '@/hooks/use-mobile';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Ban, Check, Circle, House, Minus } from 'lucide-react';
import { buildDateColumns } from '@/components/pms/grid/date-columns';
import { DateGrid } from '@/components/pms/grid/date-grid';

type Row = App.Data.UnitOwners.OwnerCalendarRowData;
type State = App.Enums.OwnerNightState;
type StateOption = { value: State; label: string };

const markers = {
    booked: { icon: Check, tone: 'bg-success/15 text-success' },
    free: { icon: Circle, tone: 'text-muted-foreground' },
    owner_stay: { icon: House, tone: 'bg-info/15 text-info' },
    blocked: { icon: Ban, tone: 'bg-warning/15 text-warning' },
    not_owned: { icon: Minus, tone: 'bg-muted text-muted-foreground' },
};

export function OwnerCalendarGrid({
    days,
    rows,
    today,
    stateOptions,
}: {
    days: string[];
    rows: Row[];
    today: string;
    stateOptions: StateOption[];
}) {
    const mobile = useIsMobile();
    const [selected, setSelected] = useState<string | null>(null);
    const active =
        rows.find((row) => String(row.roomId) === selected) ?? rows[0];
    const choices = rows.map((row) => ({
        value: String(row.roomId),
        label: `Unit ${row.roomNumber} · ${row.roomTypeName}`,
    }));
    const labels = new Map(
        stateOptions.map(({ value, label }) => [value, label]),
    );
    const gridRows = rows.map((row) => ({
        ...row,
        key: String(row.roomId),
        kind: 'row' as const,
        states: new Map(row.cells.map((cell) => [cell.date, cell.state])),
    }));

    return (
        <>
            <ul className="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                {stateOptions.map(({ value, label }) => {
                    const { icon: Icon, tone } = markers[value];

                    return (
                        <li key={value} className="flex items-center gap-2">
                            <span
                                className={`flex size-6 items-center justify-center rounded-sm ${tone}`}
                            >
                                <Icon aria-hidden className="size-4" />
                            </span>
                            {label}
                        </li>
                    );
                })}
            </ul>
            {mobile && active ? (
                <section className="grid gap-3">
                    <Select
                        items={choices}
                        value={String(active.roomId)}
                        onValueChange={setSelected}
                    >
                        <SelectTrigger
                            className="w-full"
                            aria-label="Calendar unit"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {choices.map((choice) => (
                                <SelectItem
                                    key={choice.value}
                                    value={choice.value}
                                >
                                    {choice.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <div className="grid grid-cols-7 gap-1 text-center text-xs tabular-nums">
                        {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(
                            (day) => (
                                <span
                                    key={day}
                                    className="py-1 text-muted-foreground"
                                >
                                    {day}
                                </span>
                            ),
                        )}
                        {active.cells.map((cell, index) => {
                            const { icon: Icon, tone } = markers[cell.state];
                            return (
                                <div
                                    key={cell.date}
                                    style={
                                        index === 0
                                            ? {
                                                  gridColumnStart:
                                                      ((new Date(
                                                          cell.date +
                                                              'T00:00:00Z',
                                                      ).getUTCDay() +
                                                          6) %
                                                          7) +
                                                      1,
                                              }
                                            : undefined
                                    }
                                    className={`flex min-h-11 flex-col items-center justify-center gap-1 rounded border ${tone} ${cell.date === today ? 'ring-1 ring-foreground' : ''}`}
                                    aria-current={
                                        cell.date === today ? 'date' : undefined
                                    }
                                >
                                    <time dateTime={cell.date}>
                                        {Number(cell.date.slice(-2))}
                                    </time>
                                    <Icon aria-hidden className="size-3" />
                                    <span className="sr-only">
                                        {labels.get(cell.state)}
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                </section>
            ) : (
                <DateGrid
                    aria-label="Unit availability by day"
                    rows={gridRows}
                    columns={buildDateColumns(days, today)}
                    columnWidth={52}
                    labelWidth={144}
                    bottomGap={48}
                    renderCorner={() => 'Unit'}
                    renderLabel={(row) => (
                        <div className="min-w-0">
                            <div className="truncate font-medium">
                                {row.roomNumber}
                            </div>
                            <div className="truncate text-xs text-muted-foreground">
                                {row.roomTypeName}
                            </div>
                        </div>
                    )}
                    renderCell={(row, column) => {
                        const state = row.states.get(column.date);
                        if (!state) {
                            return null;
                        }

                        const { icon: Icon, tone } = markers[state];

                        return (
                            <div
                                className={`flex size-full items-center justify-center ${tone}`}
                                title={labels.get(state)}
                            >
                                <Icon aria-hidden className="size-4" />
                                <span className="sr-only">
                                    {labels.get(state)}
                                </span>
                            </div>
                        );
                    }}
                />
            )}
        </>
    );
}
