import { Link } from '@inertiajs/react';
import { PartyPopper, Plus, Trash2 } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import type { HolidayRow } from '@/components/pms/rate-calendar/dynamic-holidays';
import { PercentInput } from '@/components/pms/rate-calendar/percent-input';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { formatBusinessDay } from '@/lib/business-date';
import { index as marketCalendar } from '@/routes/rates/market-calendar';

type Calendar = App.Data.Rates.DynamicRateCalendarData;
type HolidayDate = App.Data.Rates.DynamicRateDateData;

const MAX_HOLIDAYS = 50;

function daysText({ startsOn, endsOn }: HolidayDate): string {
    return startsOn === endsOn
        ? formatBusinessDay(startsOn)
        : `${formatBusinessDay(startsOn, 'short')} to ${formatBusinessDay(endsOn)}`;
}

/** The percent for the nights on a holiday or event: every date of a calendar, or one of them. */
export function HolidayRates({
    rows,
    calendars,
    errors,
    onChange,
}: {
    rows: HolidayRow[];
    calendars: Calendar[];
    errors: Record<string, string | undefined>;
    onChange: (rows: HolidayRow[]) => void;
}) {
    const addButton = (
        <Button
            type="button"
            variant="outline"
            disabled={rows.length >= MAX_HOLIDAYS || calendars.length === 0}
            onClick={() =>
                onChange([
                    ...rows,
                    {
                        calendar_id: String(calendars[0].id),
                        date_id: '',
                        percent: '',
                    },
                ])
            }
        >
            <Plus data-icon="inline-start" />
            Add holiday or event
        </Button>
    );

    return (
        <>
            <div className="flex flex-wrap items-start justify-between gap-3 p-5">
                <div className="flex min-w-52 flex-1 flex-col gap-1">
                    <h2 className="text-base font-medium">
                        Rate on holidays and events
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Added to the change by occupancy: 15% and 20% make 35%.
                    </p>
                </div>
                {rows.length > 0 && addButton}
            </div>
            {rows.length === 0 ? (
                <div className="border-t">
                    <EmptyState
                        icon={PartyPopper}
                        title="No holidays or events yet"
                        description="Change the rate on every date of a calendar, such as all public holidays, or on one date."
                        action={addButton}
                    />
                </div>
            ) : (
                <ul className="divide-y border-t">
                    {rows.map((row, index) => (
                        <HolidayFields
                            key={index}
                            row={row}
                            number={index + 1}
                            calendars={calendars}
                            calendarError={
                                errors[`holidays.${index}.calendar_id`]
                            }
                            dateError={errors[`holidays.${index}.date_id`]}
                            percentError={errors[`holidays.${index}.percent`]}
                            onChange={(values) =>
                                onChange(
                                    rows.map((other, position) =>
                                        position === index
                                            ? { ...other, ...values }
                                            : other,
                                    ),
                                )
                            }
                            onRemove={() =>
                                onChange(
                                    rows.filter(
                                        (_, position) => position !== index,
                                    ),
                                )
                            }
                        />
                    ))}
                </ul>
            )}
            {errors.holidays && (
                <FieldError className="border-t px-5 py-3">
                    {errors.holidays}
                </FieldError>
            )}
            <div className="flex flex-col gap-1 border-t px-5 py-4 text-sm text-muted-foreground">
                <h3 className="font-medium text-foreground">
                    Which percentage counts
                </h3>
                <p>
                    A single date wins over its calendar. When two dates fall on
                    the same night, the higher percentage counts.
                </p>
                <p>
                    Only the nights of the holiday itself change, not the night
                    before. To add your own event, go to{' '}
                    <Link
                        href={marketCalendar()}
                        className="text-foreground underline underline-offset-4"
                    >
                        Holidays and events
                    </Link>
                    .
                </p>
            </div>
        </>
    );
}

function HolidayFields({
    row,
    number,
    calendars,
    calendarError,
    dateError,
    percentError,
    onChange,
    onRemove,
}: {
    row: HolidayRow;
    number: number;
    calendars: Calendar[];
    calendarError: string | undefined;
    dateError: string | undefined;
    percentError: string | undefined;
    onChange: (values: Partial<HolidayRow>) => void;
    onRemove: () => void;
}) {
    const dates =
        calendars.find((calendar) => String(calendar.id) === row.calendar_id)
            ?.dates ?? [];
    const picked = dates.find((date) => String(date.id) === row.date_id);
    const next = dates[0];

    return (
        <li className="flex items-start gap-3 px-5 py-3">
            <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <SearchableSelect
                        aria-label={`Calendar, holiday row ${number}`}
                        className="w-full sm:w-56"
                        options={calendars.map((calendar) => ({
                            value: String(calendar.id),
                            label: calendar.name,
                        }))}
                        value={row.calendar_id}
                        onValueChange={(calendar_id) =>
                            onChange({ calendar_id, date_id: '' })
                        }
                        invalid={!!calendarError}
                        clearable={false}
                    />
                    <SearchableSelect
                        aria-label={`Date, holiday row ${number}`}
                        className="w-full sm:w-56"
                        placeholder="All dates"
                        options={dates.map((date) => ({
                            value: String(date.id),
                            label: date.name,
                            description: daysText(date),
                        }))}
                        value={row.date_id}
                        onValueChange={(date_id) => onChange({ date_id })}
                        invalid={!!dateError}
                    />
                    <PercentInput
                        name={`holiday row ${number}`}
                        value={row.percent}
                        onChange={(percent) => onChange({ percent })}
                        invalid={!!percentError}
                    />
                </div>
                <p className="text-sm text-muted-foreground">
                    {picked
                        ? daysText(picked)
                        : next
                          ? `Next: ${next.name}, ${daysText(next)}`
                          : 'No dates ahead in this calendar yet.'}
                </p>
                <FieldError>{calendarError}</FieldError>
                <FieldError>{dateError}</FieldError>
                <FieldError>{percentError}</FieldError>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Remove holiday row ${number}`}
                onClick={onRemove}
            >
                <Trash2 />
            </Button>
        </li>
    );
}
