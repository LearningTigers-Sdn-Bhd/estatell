import { router, useForm } from '@inertiajs/react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { update } from '@/routes/reservations/views';
import { sourceSelectOptions } from './booking-source-options';
import type { SortOption } from './reservation-view-menu';
import { ViewIconField } from './view-name-dialog';

type View = App.Data.Reservations.ReservationViewData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    view: View;
    /** The key of the open tab. Editing another tab keeps the page. */
    openKey: string;
    icons: EnumOption[];
    rules: EnumOption[];
    /** The Status filter options: every reservation status. */
    statuses: EnumOption[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    remarkKinds: EnumOption[];
    sorts: SortOption[];
};

/** The 12 sort values of the list: each field, both ways. */
function sortSelectOptions(sorts: SortOption[]): EnumOption[] {
    return sorts.flatMap((sort) => [
        { value: sort.value, label: `${sort.label}: ${sort.ascending}` },
        { value: `-${sort.value}`, label: `${sort.label}: ${sort.descending}` },
    ]);
}

/** A whole number from an input, or null when it is empty. */
function days(value: string): number | null {
    return value.trim() === '' ? null : Number(value);
}

function ViewEditForm({
    open,
    onOpenChange,
    view,
    openKey,
    icons,
    rules,
    statuses,
    sources,
    remarkKinds,
    sorts,
}: Props) {
    const form = useForm({
        name: view.name,
        icon: view.icon,
        rule: view.rule,
        statuses: view.statuses,
        booking_source_id: view.source,
        remark_kind: view.remark,
        shows_everyone: view.movement === 'all',
        all_dates: view.dateOffsetDays === null,
        date_offset_days:
            view.dateOffsetDays === null ? '0' : String(view.dateOffsetDays),
        date_span_days:
            view.dateSpanDays === null ? '' : String(view.dateSpanDays),
        sort: view.sort,
    });
    const isMovement =
        form.data.rule === 'arrivals' || form.data.rule === 'departures';
    const datesError =
        form.errors.date_offset_days ?? form.errors.date_span_days;

    const submit = () => {
        form.transform((data) => ({
            name: data.name,
            icon: data.icon,
            rule: data.rule,
            statuses: data.rule === 'all' ? data.statuses : [],
            booking_source_id:
                data.booking_source_id === ''
                    ? null
                    : Number(data.booking_source_id),
            remark_kind: data.remark_kind === '' ? null : data.remark_kind,
            shows_everyone: isMovement && data.shows_everyone,
            date_offset_days:
                data.all_dates && !isMovement
                    ? null
                    : (days(data.date_offset_days) ?? 0),
            date_span_days:
                data.all_dates || isMovement ? null : days(data.date_span_days),
            sort: data.sort,
            open: openKey,
        }));
        form.put(update.url({ viewKey: view.key }), {
            preserveScroll: true,
            onSuccess: () => {
                router.flushAll();
                onOpenChange(false);
            },
        });
    };

    return (
        <FormOverlay
            variant="sheet"
            open={open}
            onOpenChange={onOpenChange}
            title={`Edit ${view.name}`}
            description="Every staff member sees this view. Dates count from the business date."
            errors={form.errors}
            dirty={form.isDirty}
            processing={form.processing}
            submitLabel="Save view"
            onSubmit={submit}
        >
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="view-edit-name">Name</FieldLabel>
                <Input
                    id="view-edit-name"
                    name="name"
                    maxLength={40}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!form.errors.name}
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            <ViewIconField
                icons={icons}
                value={form.data.icon}
                onChange={(icon) => form.setData('icon', icon)}
                error={form.errors.icon}
            />
            <Field data-invalid={!!form.errors.rule}>
                <FieldLabel htmlFor="view-edit-rule">Shows</FieldLabel>
                <EnumSelect
                    id="view-edit-rule"
                    name="rule"
                    options={rules}
                    value={form.data.rule}
                    onValueChange={(rule) =>
                        form.setData(
                            'rule',
                            rule as App.Enums.ReservationViewRule,
                        )
                    }
                />
                <FieldDescription>
                    {isMovement
                        ? 'Guests arriving or departing on one date.'
                        : form.data.rule === 'in_house'
                          ? 'Rooms checked in or out that stay in the dates.'
                          : 'Stays in the dates, by reservation status.'}
                </FieldDescription>
                <FieldError>{form.errors.rule}</FieldError>
            </Field>
            {form.data.rule === 'all' && (
                <FieldSet>
                    <FieldLegend variant="label">Status</FieldLegend>
                    <FieldDescription>
                        Nothing ticked shows every status.
                    </FieldDescription>
                    <div className="grid grid-cols-2 gap-2">
                        {statuses.map((status) => (
                            <Field key={status.value} orientation="horizontal">
                                <Checkbox
                                    id={`view-edit-status-${status.value}`}
                                    checked={form.data.statuses.includes(
                                        status.value,
                                    )}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'statuses',
                                            checked === true
                                                ? [
                                                      ...form.data.statuses,
                                                      status.value,
                                                  ]
                                                : form.data.statuses.filter(
                                                      (one) =>
                                                          one !== status.value,
                                                  ),
                                        )
                                    }
                                />
                                <FieldLabel
                                    htmlFor={`view-edit-status-${status.value}`}
                                    className="font-normal"
                                >
                                    {status.label}
                                </FieldLabel>
                            </Field>
                        ))}
                    </div>
                </FieldSet>
            )}
            {isMovement && (
                <Field>
                    <FieldLabel id="view-edit-movement-label">
                        Guests
                    </FieldLabel>
                    <ToggleGroup
                        variant="outline"
                        spacing={0}
                        value={[form.data.shows_everyone ? 'all' : 'todo']}
                        onValueChange={(next) =>
                            next[0] &&
                            form.setData('shows_everyone', next[0] === 'all')
                        }
                        aria-labelledby="view-edit-movement-label"
                    >
                        <ToggleGroupItem value="todo">To do</ToggleGroupItem>
                        <ToggleGroupItem value="all">Everyone</ToggleGroupItem>
                    </ToggleGroup>
                </Field>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field data-invalid={!!form.errors.booking_source_id}>
                    <FieldLabel htmlFor="view-edit-source">Source</FieldLabel>
                    <EnumSelect
                        id="view-edit-source"
                        name="booking_source_id"
                        options={sourceSelectOptions(sources)}
                        value={form.data.booking_source_id}
                        onValueChange={(source) =>
                            form.setData('booking_source_id', source)
                        }
                        allLabel="All sources"
                    />
                    <FieldError>{form.errors.booking_source_id}</FieldError>
                </Field>
                <Field data-invalid={!!form.errors.remark_kind}>
                    <FieldLabel htmlFor="view-edit-remark">Remarks</FieldLabel>
                    <EnumSelect
                        id="view-edit-remark"
                        name="remark_kind"
                        options={remarkKinds}
                        value={form.data.remark_kind}
                        onValueChange={(remark) =>
                            form.setData('remark_kind', remark)
                        }
                        allLabel="All remarks"
                    />
                    <FieldError>{form.errors.remark_kind}</FieldError>
                </Field>
            </div>
            <FieldSet data-invalid={!!datesError}>
                <FieldLegend variant="label">Dates</FieldLegend>
                {!isMovement && (
                    <ToggleGroup
                        variant="outline"
                        spacing={0}
                        value={[form.data.all_dates ? 'all' : 'from']}
                        onValueChange={(next) =>
                            next[0] &&
                            form.setData('all_dates', next[0] === 'all')
                        }
                        aria-label="Dates"
                    >
                        <ToggleGroupItem value="from">
                            From a day
                        </ToggleGroupItem>
                        <ToggleGroupItem value="all">All dates</ToggleGroupItem>
                    </ToggleGroup>
                )}
                {(isMovement || !form.data.all_dates) && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="view-edit-offset">
                                {isMovement ? 'Day' : 'Starts'}
                            </FieldLabel>
                            <Input
                                id="view-edit-offset"
                                name="date_offset_days"
                                type="number"
                                inputMode="numeric"
                                min={-365}
                                max={365}
                                className="tabular-nums"
                                value={form.data.date_offset_days}
                                onChange={(event) =>
                                    form.setData(
                                        'date_offset_days',
                                        event.target.value,
                                    )
                                }
                            />
                            <FieldDescription>
                                Days after the business date. 0 is the business
                                date, 1 the next day.
                            </FieldDescription>
                        </Field>
                        {!isMovement && (
                            <Field>
                                <FieldLabel htmlFor="view-edit-span">
                                    Lasts
                                </FieldLabel>
                                <Input
                                    id="view-edit-span"
                                    name="date_span_days"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={366}
                                    placeholder="Open-ended"
                                    className="tabular-nums"
                                    value={form.data.date_span_days}
                                    onChange={(event) =>
                                        form.setData(
                                            'date_span_days',
                                            event.target.value,
                                        )
                                    }
                                />
                                <FieldDescription>
                                    Days, up to 366. Empty has no end.
                                </FieldDescription>
                            </Field>
                        )}
                    </div>
                )}
                <FieldError>{datesError}</FieldError>
            </FieldSet>
            <Field data-invalid={!!form.errors.sort}>
                <FieldLabel htmlFor="view-edit-sort">Sort by</FieldLabel>
                <EnumSelect
                    id="view-edit-sort"
                    name="sort"
                    options={sortSelectOptions(sorts)}
                    value={form.data.sort}
                    onValueChange={(sort) => form.setData('sort', sort)}
                />
                <FieldError>{form.errors.sort}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/** Edit every value of a view. The form starts fresh each time the Sheet opens. */
export function ViewEditSheet(props: Props) {
    const key = useFreshOnOpen(props.open);

    return <ViewEditForm key={`${key}-${props.view.key}`} {...props} />;
}
