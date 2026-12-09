import { useForm } from '@inertiajs/react';
import { Plus, Save, Trash2, Utensils } from 'lucide-react';
import { PanelHeading } from '@/components/pms/panel-heading';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { SaveBar } from '@/components/pms/save-bar';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { update } from '@/routes/settings/meal-periods';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type MealPeriod = App.Data.Meals.MealPeriodData;

type Row = {
    id: number | null;
    name: string;
    meal_type: App.Enums.MealType;
    starts_at: string;
    ends_at: string;
    active: boolean;
};

function toRows(mealPeriods: MealPeriod[]): Row[] {
    return mealPeriods.map((mealPeriod) => ({
        id: mealPeriod.id,
        name: mealPeriod.name,
        meal_type: mealPeriod.mealType,
        starts_at: mealPeriod.startsAt,
        ends_at: mealPeriod.endsAt,
        active: mealPeriod.active,
    }));
}

export function MealPeriodsForm({
    mealPeriods,
    maxPeriods,
    mealTypes,
}: {
    mealPeriods: MealPeriod[];
    maxPeriods: number;
    mealTypes: EnumOption[];
}) {
    const form = useForm<{ meal_periods: Row[] }>({
        meal_periods: toRows(mealPeriods),
    });
    const rows = form.data.meal_periods;
    const guard = useUnsavedChanges(form.isDirty);
    const errors = form.errors as Record<string, string | undefined>;
    const canAdd = rows.length < maxPeriods;

    const setRow = (index: number, values: Partial<Row>) => {
        form.setData(
            'meal_periods',
            rows.map((row, position) =>
                position === index ? { ...row, ...values } : row,
            ),
        );
    };

    const addRow = () => {
        form.setData('meal_periods', [
            ...rows,
            {
                id: null,
                name: '',
                meal_type: 'other',
                starts_at: '',
                ends_at: '',
                active: true,
            },
        ]);
    };

    // Saved periods are never deleted, so only a row that is not saved yet can be removed.
    const removeRow = (index: number) => {
        form.setData(
            'meal_periods',
            rows.filter((_, position) => position !== index),
        );
        form.clearErrors();
    };

    const save = (onSaved?: () => void) => {
        form.put(update.url(), {
            preserveScroll: true,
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
        <form onSubmit={submit} className="flex flex-col gap-5">
            <PanelHeading
                icon={Utensils}
                title="Meal periods"
                description="When meals are served. Package inclusions and the kitchen meal count use these periods. Type sets which pax column of the Occupancy report counts the meal. They are listed by start time after you save."
            />

            {rows.length === 0 ? (
                <EmptyState
                    title="No meal periods"
                    description="Add the first time a meal is served."
                    action={
                        <Button type="button" onClick={addRow}>
                            <Plus data-icon="inline-start" />
                            Add meal period
                        </Button>
                    }
                />
            ) : (
                <div className="overflow-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Served</TableHead>
                                <TableHead>Name</TableHead>
                                <TableHead>Type</TableHead>
                                <TableHead>Starts at</TableHead>
                                <TableHead>Ends at</TableHead>
                                <TableHead>
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((row, index) => (
                                <TableRow key={row.id ?? `new-${index}`}>
                                    <TableCell className="align-top">
                                        <span className="flex h-9 items-center">
                                            <Switch
                                                size="sm"
                                                checked={row.active}
                                                aria-label={`Make ${row.name || `period ${index + 1}`} ${row.active ? 'not served' : 'served'}`}
                                                onCheckedChange={(active) =>
                                                    setRow(index, { active })
                                                }
                                            />
                                        </span>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <Input
                                            aria-label={`Name of meal period ${index + 1}`}
                                            placeholder="e.g. Hi-tea"
                                            maxLength={100}
                                            value={row.name}
                                            onChange={(event) =>
                                                setRow(index, {
                                                    name: event.target.value,
                                                })
                                            }
                                            aria-invalid={
                                                !!errors[
                                                    `meal_periods.${index}.name`
                                                ]
                                            }
                                        />
                                        <FieldError>
                                            {
                                                errors[
                                                    `meal_periods.${index}.name`
                                                ]
                                            }
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="w-36 align-top">
                                        <EnumSelect
                                            aria-label={`Type of meal period ${index + 1}`}
                                            options={mealTypes}
                                            value={row.meal_type}
                                            onValueChange={(value) =>
                                                setRow(index, {
                                                    meal_type:
                                                        value as App.Enums.MealType,
                                                })
                                            }
                                            aria-invalid={
                                                !!errors[
                                                    `meal_periods.${index}.meal_type`
                                                ]
                                            }
                                        />
                                        <FieldError>
                                            {
                                                errors[
                                                    `meal_periods.${index}.meal_type`
                                                ]
                                            }
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <Input
                                            aria-label={`Start time of meal period ${index + 1}`}
                                            type="time"
                                            className="w-32"
                                            value={row.starts_at}
                                            onChange={(event) =>
                                                setRow(index, {
                                                    starts_at:
                                                        event.target.value,
                                                })
                                            }
                                            aria-invalid={
                                                !!errors[
                                                    `meal_periods.${index}.starts_at`
                                                ]
                                            }
                                        />
                                        <FieldError>
                                            {
                                                errors[
                                                    `meal_periods.${index}.starts_at`
                                                ]
                                            }
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <Input
                                            aria-label={`End time of meal period ${index + 1}`}
                                            type="time"
                                            className="w-32"
                                            value={row.ends_at}
                                            onChange={(event) =>
                                                setRow(index, {
                                                    ends_at: event.target.value,
                                                })
                                            }
                                            aria-invalid={
                                                !!errors[
                                                    `meal_periods.${index}.ends_at`
                                                ]
                                            }
                                        />
                                        <FieldError>
                                            {
                                                errors[
                                                    `meal_periods.${index}.ends_at`
                                                ]
                                            }
                                        </FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <div className="flex justify-end">
                                            {row.id === null && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label={`Remove ${row.name || `meal period ${index + 1}`}`}
                                                    onClick={() =>
                                                        removeRow(index)
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colSpan={6}>
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <p className="text-sm font-normal text-muted-foreground">
                                            Turn a period off to stop offering
                                            it. Saved periods are not deleted.
                                        </p>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={!canAdd}
                                            onClick={addRow}
                                        >
                                            <Plus data-icon="inline-start" />
                                            Add meal period
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableFooter>
                    </Table>
                </div>
            )}

            <FieldError>{errors.meal_periods}</FieldError>
            {form.isDirty && (
                <SaveBar
                    name="Meal periods"
                    processing={form.processing}
                    onDiscard={() => {
                        form.reset();
                        form.clearErrors();
                    }}
                    saveButton={
                        <Button
                            type="submit"
                            disabled={form.processing}
                            focusableWhenDisabled
                        >
                            {form.processing ? (
                                <Spinner data-icon="inline-start" />
                            ) : (
                                <Save data-icon="inline-start" />
                            )}
                            Save
                        </Button>
                    }
                />
            )}
            <UnsavedChangesDialog
                guard={guard}
                name="Meal periods"
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </form>
    );
}
