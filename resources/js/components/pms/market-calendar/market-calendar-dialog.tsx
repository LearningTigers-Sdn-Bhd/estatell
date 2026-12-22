import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import type { MarketRoutes } from '@/components/pms/market-calendar/market-routes';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';

/** Adds a calendar when none is passed, and edits the given one otherwise. */
export function MarketCalendarDialog({
    calendar,
    routes,
    forProperty,
    onClose,
}: {
    calendar: App.Data.Rates.MarketCalendarData | null;
    routes: MarketRoutes;
    forProperty: boolean;
    onClose: () => void;
}) {
    const form = useForm({
        name: calendar?.name ?? '',
        reminds_hotels: calendar?.remindsHotels ?? forProperty,
    });

    return (
        <FormOverlay
            variant="dialog"
            open
            onOpenChange={(open) => !open && onClose()}
            title={calendar ? `Edit ${calendar.name}` : 'Add calendar'}
            description={
                forProperty
                    ? 'Only your property sees its dates, on the rate calendar.'
                    : 'Hotels see its dates on their rate calendar.'
            }
            errors={form.errors}
            onSubmit={() =>
                form.submit(routes.saveCalendar(calendar?.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            submitLabel={calendar ? 'Save calendar' : 'Add calendar'}
            processing={form.processing}
        >
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="calendar-name">Name</FieldLabel>
                <Input
                    id="calendar-name"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    placeholder={
                        forProperty
                            ? 'e.g. Our events'
                            : 'e.g. Singapore school holidays'
                    }
                    autoComplete="off"
                    aria-invalid={!!form.errors.name}
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            <Field orientation="horizontal">
                <FieldContent>
                    <FieldLabel htmlFor="calendar-reminds">
                        {forProperty ? 'Remind staff' : 'Remind hotels'}
                    </FieldLabel>
                    <FieldDescription>
                        {forProperty
                            ? 'Staff who manage rates are told to check them 60 and 14 days before each date.'
                            : 'Hotels that see a date are told to check their rates 60 and 14 days before it.'}
                    </FieldDescription>
                </FieldContent>
                <Switch
                    id="calendar-reminds"
                    checked={form.data.reminds_hotels}
                    onCheckedChange={(checked) =>
                        form.setData('reminds_hotels', checked)
                    }
                />
            </Field>
        </FormOverlay>
    );
}
