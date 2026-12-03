import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { end, share, store } from '@/routes/settings/unit-owners/units';
import { OwnerShareField } from './owner-share-field';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;
type Unit = App.Data.UnitOwners.UnitOwnerUnitData;
type Room = App.Data.UnitOwners.UnitOwnerRoomOptionData;

const refreshedProps = ['owners', 'rooms'];

export function AddUnitForm({
    unitOwner,
    rooms,
    today,
    defaultShare,
    onClose,
}: {
    unitOwner: UnitOwner;
    rooms: Room[];
    today: string;
    defaultShare: string;
    onClose: () => void;
}) {
    const form = useForm({
        room_id: '',
        starts_on: today,
        share: defaultShare,
    });
    const items = rooms.map((room) => ({
        value: String(room.id),
        label: `${room.number} · ${room.roomTypeName}`,
    }));

    return (
        <FormOverlay
            variant="dialog"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title="Add unit"
            description={`Assign a unit to ${unitOwner.name}.`}
            errors={form.errors}
            submitLabel="Add unit"
            processing={form.processing}
            submitDisabled={!form.data.room_id}
            onSubmit={() =>
                form.submit(store({ unitOwner: unitOwner.id }), {
                    only: refreshedProps,
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <Field data-invalid={!!form.errors.room_id}>
                <FieldLabel htmlFor="unit-owner-room">Unit</FieldLabel>
                <Select
                    name="room_id"
                    value={form.data.room_id || null}
                    items={items}
                    onValueChange={(value) =>
                        form.setData('room_id', value ?? '')
                    }
                >
                    <SelectTrigger
                        id="unit-owner-room"
                        aria-invalid={!!form.errors.room_id}
                    >
                        <SelectValue
                            placeholder={
                                rooms.length
                                    ? 'Choose a unit'
                                    : 'No units available'
                            }
                        />
                    </SelectTrigger>
                    <SelectContent alignItemWithTrigger={false}>
                        <SelectGroup>
                            {items.map((item) => (
                                <SelectItem key={item.value} value={item.value}>
                                    {item.label}
                                </SelectItem>
                            ))}
                        </SelectGroup>
                    </SelectContent>
                </Select>
                <FieldError>{form.errors.room_id}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.starts_on}>
                <FieldLabel htmlFor="ownership-start">Owner since</FieldLabel>
                <Input
                    id="ownership-start"
                    type="date"
                    required
                    value={form.data.starts_on}
                    aria-invalid={!!form.errors.starts_on}
                    onChange={(event) =>
                        form.setData('starts_on', event.target.value)
                    }
                />
                <FieldError>{form.errors.starts_on}</FieldError>
            </Field>
            <OwnerShareField
                value={form.data.share}
                error={form.errors.share}
                onChange={(value) => form.setData('share', value)}
            />
        </FormOverlay>
    );
}

export function EditOwnershipShareForm({
    unitOwner,
    unit,
    onClose,
}: {
    unitOwner: UnitOwner;
    unit: Unit;
    onClose: () => void;
}) {
    const form = useForm({ share: unit.sharePercent });

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title="Edit owner share"
            description={`${unitOwner.name} · ${unit.roomNumber}`}
            errors={form.errors}
            submitLabel="Save owner share"
            processing={form.processing}
            onSubmit={() =>
                form.submit(
                    share({
                        unitOwner: unitOwner.id,
                        contract: unit.contractId,
                    }),
                    {
                        only: ['owners'],
                        preserveScroll: true,
                        onSuccess: onClose,
                    },
                )
            }
        >
            <OwnerShareField
                value={form.data.share}
                error={form.errors.share}
                onChange={(value) => form.setData('share', value)}
            />
        </FormOverlay>
    );
}

export function EndOwnershipForm({
    unitOwner,
    unit,
    today,
    onClose,
}: {
    unitOwner: UnitOwner;
    unit: Unit;
    today: string;
    onClose: () => void;
}) {
    const form = useForm({
        ends_on: today < unit.startsOn ? unit.startsOn : today,
    });

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title="End ownership"
            description={`${unitOwner.name} · ${unit.roomNumber}`}
            errors={form.errors}
            submitLabel="End ownership"
            processing={form.processing}
            onSubmit={() =>
                form.submit(
                    end({ unitOwner: unitOwner.id, contract: unit.contractId }),
                    {
                        only: refreshedProps,
                        preserveScroll: true,
                        onSuccess: onClose,
                    },
                )
            }
        >
            <Field data-invalid={!!form.errors.ends_on}>
                <FieldLabel htmlFor="ownership-end">
                    Last night owned
                </FieldLabel>
                <Input
                    id="ownership-end"
                    type="date"
                    required
                    min={unit.startsOn}
                    value={form.data.ends_on}
                    aria-invalid={!!form.errors.ends_on}
                    onChange={(event) =>
                        form.setData('ends_on', event.target.value)
                    }
                />
                <FieldError>{form.errors.ends_on}</FieldError>
            </Field>
        </FormOverlay>
    );
}
