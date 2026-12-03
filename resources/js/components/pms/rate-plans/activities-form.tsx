import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FieldError } from '@/components/ui/field';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { update } from '@/routes/settings/rate-plans/activities';

type RatePlan = App.Data.Rates.RatePlanData;
type Activity = App.Data.Rates.RatePlanActivityData;
type Facility = App.Data.Rates.RatePlanActivityFacilityData;
type Option = { value: string; label: string };
type Row = {
    id: number | null;
    facility_id: string;
    facility_session_id: string;
    /** The stay day as staff see it: 1 is the arrival day. */
    day: string;
    is_default_selected: boolean;
};

const anyTime = 'Pick on booking';

/**
 * The activities a package suggests on the booking form: an activity on a stay day, with an optional session. They only
 * pre-fill the form; staff tick or untick each one and nothing is booked until they save the booking.
 */
export function ActivitiesForm({
    ratePlan,
    activities,
    facilities,
}: {
    ratePlan: RatePlan;
    activities: Activity[];
    facilities: Facility[];
}) {
    const form = useForm<{ activities: Row[] }>({
        activities: activities.map((activity) => ({
            id: activity.id,
            facility_id: String(activity.facilityId),
            facility_session_id:
                activity.facilitySessionId === null
                    ? ''
                    : String(activity.facilitySessionId),
            day: String(activity.dayOffset + 1),
            is_default_selected: activity.isDefaultSelected,
        })),
    });
    const guard = useUnsavedChanges(form.isDirty);
    const rows = form.data.activities;
    const errors = form.errors as Record<string, string | undefined>;
    const error = (index: number, field: string) =>
        errors[`activities.${index}.${field}`];

    const facilityOptions: Option[] = facilities.map((facility) => ({
        value: String(facility.id),
        label: facility.active ? facility.name : `${facility.name} (inactive)`,
    }));
    const sessionOptions = (facilityId: string): Option[] =>
        (
            facilities.find((facility) => String(facility.id) === facilityId)
                ?.sessions ?? []
        ).map((session) => ({
            value: String(session.id),
            label: `${session.startsAt}–${session.endsAt}`,
        }));
    const firstActive = facilities.find((facility) => facility.active);

    const setRows = (next: Row[]) => form.setData('activities', next);

    const setRow = (index: number, values: Partial<Row>) => {
        setRows(
            rows.map((row, position) =>
                position === index ? { ...row, ...values } : row,
            ),
        );
    };

    const addRow = () => {
        setRows([
            ...rows,
            {
                id: null,
                facility_id: firstActive ? String(firstActive.id) : '',
                facility_session_id: '',
                day: '1',
                is_default_selected: true,
            },
        ]);
    };

    const moveRow = (index: number, step: -1 | 1) => {
        const next = [...rows];
        [next[index], next[index + step]] = [next[index + step], next[index]];
        setRows(next);
    };

    const addButton = (
        <Button
            type="button"
            variant="outline"
            onClick={addRow}
            disabled={!firstActive}
        >
            <Plus data-icon="inline-start" />
            Add activity
        </Button>
    );

    const save = (onSaved?: () => void) => {
        form.transform((data) => ({
            activities: data.activities.map((row) => ({
                id: row.id,
                facility_id: row.facility_id,
                facility_session_id: row.facility_session_id || null,
                day_offset: Number(row.day) - 1,
                is_default_selected: row.is_default_selected,
            })),
        }));
        form.put(update.url({ ratePlan: ratePlan.id }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.setDefaults();
                onSaved?.();
            },
        });
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        save();
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-6">
            {rows.length === 0 ? (
                <EmptyState
                    title="No activities"
                    description={
                        firstActive
                            ? 'Add the tours and activities this package comes with, such as a river safari on day 2. The booking form ticks them for staff to confirm.'
                            : 'Add an activity in Settings › Facilities first.'
                    }
                    action={addButton}
                />
            ) : (
                <div className="overflow-auto rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Activity</TableHead>
                                <TableHead>Stay day</TableHead>
                                <TableHead>Session</TableHead>
                                <TableHead>Ticked on booking</TableHead>
                                <TableHead className="w-32">
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((row, index) => (
                                <TableRow key={row.id ?? `new-${index}`}>
                                    <TableCell className="align-top">
                                        <EnumSelect
                                            aria-label="Activity"
                                            className="w-56"
                                            options={facilityOptions}
                                            value={row.facility_id}
                                            onValueChange={(value) =>
                                                setRow(index, {
                                                    facility_id: value,
                                                    facility_session_id: '',
                                                })
                                            }
                                            aria-invalid={
                                                !!error(index, 'facility_id')
                                            }
                                        />
                                        <FieldError>
                                            {error(index, 'facility_id')}
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <InputGroup className="w-28">
                                            <InputGroupAddon>
                                                Day
                                            </InputGroupAddon>
                                            <InputGroupInput
                                                aria-label="Stay day"
                                                type="number"
                                                min="1"
                                                max="61"
                                                inputMode="numeric"
                                                value={row.day}
                                                onChange={(event) =>
                                                    setRow(index, {
                                                        day: event.target.value,
                                                    })
                                                }
                                                aria-invalid={
                                                    !!error(index, 'day_offset')
                                                }
                                            />
                                        </InputGroup>
                                        <FieldError>
                                            {error(index, 'day_offset')}
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <EnumSelect
                                            aria-label="Session"
                                            className="w-44"
                                            options={sessionOptions(
                                                row.facility_id,
                                            )}
                                            allLabel={anyTime}
                                            value={row.facility_session_id}
                                            onValueChange={(value) =>
                                                setRow(index, {
                                                    facility_session_id: value,
                                                })
                                            }
                                            aria-invalid={
                                                !!error(
                                                    index,
                                                    'facility_session_id',
                                                )
                                            }
                                        />
                                        <FieldError>
                                            {error(
                                                index,
                                                'facility_session_id',
                                            )}
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <Checkbox
                                            aria-label="Ticked on booking"
                                            className="mt-2"
                                            checked={row.is_default_selected}
                                            onCheckedChange={(checked) =>
                                                setRow(index, {
                                                    is_default_selected:
                                                        checked === true,
                                                })
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <div className="flex gap-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Move up"
                                                disabled={index === 0}
                                                onClick={() =>
                                                    moveRow(index, -1)
                                                }
                                            >
                                                <ArrowUp />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Move down"
                                                disabled={
                                                    index === rows.length - 1
                                                }
                                                onClick={() =>
                                                    moveRow(index, 1)
                                                }
                                            >
                                                <ArrowDown />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Remove activity"
                                                onClick={() =>
                                                    setRows(
                                                        rows.filter(
                                                            (_, position) =>
                                                                position !==
                                                                index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colSpan={5}>
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <p className="text-sm font-normal whitespace-normal text-muted-foreground">
                                            Day 1 is the arrival day. These only
                                            pre-fill the booking form: staff
                                            tick or untick each one. Ticked
                                            activities are booked In package,
                                            with no charge; add the
                                            activity&apos;s revenue on the
                                            Inclusions tab.
                                        </p>
                                        {addButton}
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableFooter>
                    </Table>
                </div>
            )}
            <FieldError>{errors.activities}</FieldError>
            <footer className="flex justify-end gap-2">
                <Button
                    type="submit"
                    disabled={form.processing}
                    focusableWhenDisabled
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    Save activities
                </Button>
            </footer>
            <UnsavedChangesDialog
                guard={guard}
                name={ratePlan.name}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </form>
    );
}
