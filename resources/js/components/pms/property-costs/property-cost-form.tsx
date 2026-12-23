import { router, useForm } from '@inertiajs/react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { Alert, AlertDescription } from '@/components/ui/alert';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { store, update } from '@/routes/finance/property-costs';
import { configuration } from '@/routes/settings/unit-owners';
import { PropertyCostRoomPicker } from './property-cost-room-picker';

type Cost = App.Data.OwnerStatements.PropertyCostRowData;
type Room = App.Data.OwnerStatements.OwnerStatementRoomOptionData;

export type CostOptions = {
    categories: EnumOption[];
    recurrences: EnumOption[];
    scopes: EnumOption[];
    allocations: EnumOption[];
};

const allocationHelp: Record<string, string> = {
    equally: 'Each covered unit gets an equal share of the cost.',
    by_nights: 'Units with more booked nights carry more of the cost.',
};

export function PropertyCostForm({
    cost,
    rooms,
    options,
    month,
    currentMonth,
    currencyCode,
    canManageCategories,
    onClose,
}: {
    cost: Cost | null;
    rooms: Room[];
    options: CostOptions;
    month: string;
    currentMonth: string;
    currencyCode?: string;
    canManageCategories: boolean;
    onClose: () => void;
}) {
    const form = useForm({
        name: cost?.name ?? '',
        category: cost?.category ?? '',
        amount: cost?.amount ?? '',
        recurrence: cost?.recurrence ?? 'once',
        starts_on: cost?.startsOn.slice(0, 7) ?? month,
        ends_on: cost?.endsOn?.slice(0, 7) ?? '',
        scope: cost?.scope ?? 'all_units',
        room_ids: cost?.roomIds ?? [],
        allocation: cost?.allocation ?? 'equally',
        notes: cost?.notes ?? '',
    });
    const { data, errors, setData } = form;
    const roomError = Object.entries(errors).find(
        ([name]) => name === 'room_ids' || name.startsWith('room_ids.'),
    )?.[1];
    const monthly = data.recurrence === 'monthly';
    const chosen = data.scope === 'chosen_units';
    const affectsPast =
        cost !== null &&
        (cost.startsOn.slice(0, 7) < currentMonth ||
            (data.starts_on !== '' && data.starts_on < currentMonth));

    function save() {
        form.transform((values) => ({
            ...values,
            ends_on: monthly ? values.ends_on : null,
            room_ids: chosen ? values.room_ids : [],
        }));
        form.submit(cost ? update({ propertyCost: cost.id }) : store(), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormOverlay
            variant="sheet"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title={cost ? 'Edit cost' : 'Add cost'}
            description="A cost applies to the whole month it falls in. It is shared in the same ratio as revenue: each owner carries their share."
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            submitLabel={cost ? 'Save cost' : 'Add cost'}
            onSubmit={save}
        >
            {affectsPast && (
                <Alert>
                    <AlertDescription>
                        Issued statements keep their original figures. They show
                        Out of date if the figures change for a past month.
                    </AlertDescription>
                </Alert>
            )}
            <Field data-invalid={!!errors.name}>
                <FieldLabel htmlFor="property-cost-name">Name</FieldLabel>
                <Input
                    id="property-cost-name"
                    name="name"
                    required
                    maxLength={120}
                    value={data.name}
                    aria-invalid={!!errors.name}
                    onChange={(event) => setData('name', event.target.value)}
                />
                <FieldError>{errors.name}</FieldError>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field data-invalid={!!errors.category}>
                    <FieldLabel htmlFor="property-cost-category">
                        Category
                    </FieldLabel>
                    <EnumSelect
                        id="property-cost-category"
                        name="category"
                        placeholder="Choose a category"
                        options={options.categories}
                        value={data.category}
                        aria-invalid={!!errors.category}
                        onValueChange={(value) => setData('category', value)}
                        onOpenChange={(open) => {
                            // One may have been added in the other tab.
                            if (open && canManageCategories)
                                router.reload({ only: ['categories'] });
                        }}
                    />
                    <FieldDescription>
                        {canManageCategories ? (
                            // A new tab, so the cost typed so far is kept.
                            <a
                                href={`${configuration.url()}#cost-categories`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Add or edit categories
                            </a>
                        ) : (
                            'A manager can add categories in Owners › Configuration.'
                        )}
                    </FieldDescription>
                    <FieldError>{errors.category}</FieldError>
                </Field>
                <Field data-invalid={!!errors.amount}>
                    <FieldLabel htmlFor="property-cost-amount">
                        {currencyCode ? `Amount (${currencyCode})` : 'Amount'}
                    </FieldLabel>
                    <Input
                        id="property-cost-amount"
                        name="amount"
                        inputMode="decimal"
                        required
                        placeholder="0.00"
                        value={data.amount}
                        aria-invalid={!!errors.amount}
                        onChange={(event) =>
                            setData('amount', event.target.value)
                        }
                    />
                    <FieldError>{errors.amount}</FieldError>
                </Field>
            </div>
            <Field data-invalid={!!errors.recurrence}>
                <FieldLabel id="property-cost-repeats">Repeats</FieldLabel>
                <ToggleGroup
                    variant="outline"
                    spacing={0}
                    value={[data.recurrence]}
                    aria-labelledby="property-cost-repeats"
                    onValueChange={([value]) => {
                        if (value)
                            setData('recurrence', value as Cost['recurrence']);
                    }}
                >
                    {options.recurrences.map(({ value, label }) => (
                        <ToggleGroupItem
                            key={value}
                            value={value}
                            type="button"
                        >
                            {label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <FieldError>{errors.recurrence}</FieldError>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field data-invalid={!!errors.starts_on}>
                    <FieldLabel htmlFor="property-cost-from">
                        {monthly ? 'From' : 'Month'}
                    </FieldLabel>
                    <Input
                        id="property-cost-from"
                        name="starts_on"
                        type="month"
                        required
                        placeholder="YYYY-MM"
                        value={data.starts_on}
                        aria-invalid={!!errors.starts_on}
                        onChange={(event) =>
                            setData('starts_on', event.target.value)
                        }
                    />
                    <FieldError>{errors.starts_on}</FieldError>
                </Field>
                {monthly && (
                    <Field data-invalid={!!errors.ends_on}>
                        <FieldLabel htmlFor="property-cost-until">
                            Until (optional)
                        </FieldLabel>
                        <Input
                            id="property-cost-until"
                            name="ends_on"
                            type="month"
                            min={data.starts_on}
                            placeholder="YYYY-MM"
                            value={data.ends_on}
                            aria-invalid={!!errors.ends_on}
                            onChange={(event) =>
                                setData('ends_on', event.target.value)
                            }
                        />
                        <FieldError>{errors.ends_on}</FieldError>
                    </Field>
                )}
            </div>
            <Field data-invalid={!!errors.scope}>
                <FieldLabel id="property-cost-covers">Covers</FieldLabel>
                <ToggleGroup
                    variant="outline"
                    spacing={0}
                    value={[data.scope]}
                    aria-labelledby="property-cost-covers"
                    onValueChange={([value]) => {
                        if (value) setData('scope', value as Cost['scope']);
                    }}
                >
                    {options.scopes.map(({ value, label }) => (
                        <ToggleGroupItem
                            key={value}
                            value={value}
                            type="button"
                        >
                            {label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <FieldError>{errors.scope}</FieldError>
            </Field>
            {chosen && (
                <PropertyCostRoomPicker
                    rooms={rooms}
                    roomIds={data.room_ids}
                    error={roomError}
                    onChange={(ids) => {
                        setData('room_ids', ids);
                        form.clearErrors();
                    }}
                />
            )}
            <Field data-invalid={!!errors.allocation}>
                <FieldLabel htmlFor="property-cost-allocation">
                    Allocation
                </FieldLabel>
                <EnumSelect
                    id="property-cost-allocation"
                    name="allocation"
                    options={options.allocations.map((option) => ({
                        ...option,
                        description: allocationHelp[option.value],
                    }))}
                    value={data.allocation}
                    aria-invalid={!!errors.allocation}
                    onValueChange={(value) =>
                        setData('allocation', value as Cost['allocation'])
                    }
                />
                <FieldDescription>
                    {allocationHelp[data.allocation]}
                </FieldDescription>
                <FieldError>{errors.allocation}</FieldError>
            </Field>
            <Field data-invalid={!!errors.notes}>
                <FieldLabel htmlFor="property-cost-notes">
                    Notes (optional)
                </FieldLabel>
                <Textarea
                    id="property-cost-notes"
                    name="notes"
                    maxLength={300}
                    rows={3}
                    value={data.notes}
                    aria-invalid={!!errors.notes}
                    onChange={(event) => setData('notes', event.target.value)}
                />
                <FieldError>{errors.notes}</FieldError>
            </Field>
        </FormOverlay>
    );
}
