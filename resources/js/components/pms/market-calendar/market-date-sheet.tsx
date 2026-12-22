import { useForm } from '@inertiajs/react';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import type { MarketRoutes } from '@/components/pms/market-calendar/market-routes';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import type { MultiComboboxOption } from '@/components/pms/multi-combobox';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';

/** Adds a holiday or event when none is passed, and edits the given one otherwise. */
export function MarketDateSheet({
    date,
    calendars,
    calendarId,
    stateOptions,
    routes,
    forProperty,
    onClose,
}: {
    date: App.Data.Rates.MarketDateData | null;
    /** The calendars that take dates by hand. */
    calendars: App.Data.Rates.MarketCalendarData[];
    /** The calendar picked at first when adding. */
    calendarId: string;
    stateOptions: MultiComboboxOption[];
    routes: MarketRoutes;
    /** A property's own date always counts for it, so it has no states. */
    forProperty: boolean;
    onClose: () => void;
}) {
    const form = useForm({
        market_calendar_id: date ? String(date.calendarId) : calendarId,
        name: date?.name ?? '',
        starts_on: date?.startsOn ?? '',
        ends_on: date?.endsOn ?? '',
        states: date?.states ?? [],
        city: date?.city ?? '',
        may_change: date?.mayChange ?? false,
    });
    const { data, errors, setData } = form;

    return (
        <FormOverlay
            variant="sheet"
            open
            onOpenChange={(open) => !open && onClose()}
            title={date ? `Edit ${date.name}` : 'Add holiday or event'}
            errors={errors}
            dirty={form.isDirty}
            onSubmit={() =>
                form.submit(routes.saveDate(date?.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            submitLabel={date ? 'Save date' : 'Add date'}
            processing={form.processing}
        >
            <Field data-invalid={!!errors.market_calendar_id}>
                <FieldLabel htmlFor="date-calendar">Calendar</FieldLabel>
                <EnumSelect
                    id="date-calendar"
                    options={calendars.map((calendar) => ({
                        value: String(calendar.id),
                        label: calendar.name,
                    }))}
                    value={data.market_calendar_id}
                    onValueChange={(value) =>
                        setData('market_calendar_id', value)
                    }
                    placeholder="Choose a calendar"
                    aria-invalid={!!errors.market_calendar_id}
                />
                {calendars.some(
                    (calendar) =>
                        String(calendar.id) === data.market_calendar_id &&
                        !calendar.shown,
                ) && (
                    <FieldDescription>
                        This calendar is hidden from your rate calendar. Turn it
                        on to see the date there.
                    </FieldDescription>
                )}
                <FieldError>{errors.market_calendar_id}</FieldError>
            </Field>
            <Field data-invalid={!!errors.name}>
                <FieldLabel htmlFor="date-name">
                    Holiday or event name
                </FieldLabel>
                <Input
                    id="date-name"
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                    placeholder="e.g. UMS Convocation"
                    autoComplete="off"
                    aria-invalid={!!errors.name}
                />
                <FieldError>{errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!(errors.starts_on ?? errors.ends_on)}>
                <FieldLabel htmlFor="date-range">Dates</FieldLabel>
                <DateRangePicker
                    id="date-range"
                    from={data.starts_on}
                    to={data.ends_on}
                    onChange={(from, to) =>
                        setData((current) => ({
                            ...current,
                            starts_on: from,
                            ends_on: to,
                        }))
                    }
                    aria-invalid={!!(errors.starts_on ?? errors.ends_on)}
                />
                <FieldError>{errors.starts_on ?? errors.ends_on}</FieldError>
            </Field>
            {!forProperty && (
                <Field data-invalid={!!errors.states}>
                    <FieldLabel htmlFor="date-states">States</FieldLabel>
                    <MultiCombobox
                        id="date-states"
                        name="states"
                        items={stateOptions}
                        value={data.states}
                        onValueChange={(states) => setData('states', states)}
                        placeholder="Everywhere"
                        emptyLabel="No matching states."
                        invalid={!!errors.states}
                    />
                    <FieldDescription>
                        Only hotels in these states see the date. Leave empty
                        for every hotel.
                    </FieldDescription>
                    <FieldError>{errors.states}</FieldError>
                </Field>
            )}
            <Field data-invalid={!!errors.city}>
                <FieldLabel htmlFor="date-city">City (optional)</FieldLabel>
                <Input
                    id="date-city"
                    value={data.city}
                    onChange={(event) => setData('city', event.target.value)}
                    placeholder="e.g. Kota Kinabalu"
                    autoComplete="off"
                    aria-invalid={!!errors.city}
                />
                {!forProperty && (
                    <FieldDescription>
                        Shown to hotels. It does not limit who sees the date.
                    </FieldDescription>
                )}
                <FieldError>{errors.city}</FieldError>
            </Field>
            <Field orientation="horizontal">
                <FieldContent>
                    <FieldLabel htmlFor="date-may-change">
                        Date may change
                    </FieldLabel>
                    <FieldDescription>
                        For a date that is not confirmed yet.
                    </FieldDescription>
                </FieldContent>
                <Switch
                    id="date-may-change"
                    checked={data.may_change}
                    onCheckedChange={(checked) =>
                        setData('may_change', checked)
                    }
                />
            </Field>
        </FormOverlay>
    );
}
