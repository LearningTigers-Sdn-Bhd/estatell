import { useForm } from '@inertiajs/react';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { MultiSelectWithAll } from '@/components/pms/multi-select-with-all';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button } from '@/components/ui/button';
import { DialogClose, DialogFooter } from '@/components/ui/dialog';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/front-desk/room-blocks';

type Block = App.Data.Rooms.RoomBlockData;
type Room = App.Data.Rooms.RoomBlockRoomData;
type Option = { value: string; label: string };

type FormData = {
    room_ids: number[];
    bed_id: string;
    reason: App.Enums.RoomBlockReason;
    starts_on: string;
    ends_on: string;
    notes: string;
};

/** A new block for picked rooms, or one room and its bed, with the nights picked, as the Timeline opens it. */
export type RoomBlockStart = {
    roomIds: number[];
    bedId: number | null;
    startsOn: string;
    endsOn: string;
};

/**
 * The Block room form inside a Dialog: create a block, or edit the reason, nights and notes of one. The Room blocks
 * page picks one or more rooms here; a bed can only be picked when one dorm room is picked. The Timeline passes
 * `start`, so the rooms are fixed; with one dorm room only the bed can change. Both save
 * through the room block routes, which redirect back to the page that opened the form.
 */
export function RoomBlockForm({
    block,
    start,
    rooms,
    reasons,
    today,
    maxNights,
    onDone,
}: {
    block: Block | null;
    start?: RoomBlockStart;
    rooms: Room[];
    reasons: Option[];
    today: string;
    maxNights: number;
    onDone: () => void;
}) {
    const form = useForm<FormData>({
        room_ids: start ? start.roomIds : [],
        bed_id: block?.bedId
            ? String(block.bedId)
            : start?.bedId
              ? String(start.bedId)
              : '',
        reason: block?.reason ?? 'maintenance',
        starts_on: block?.startsOn ?? start?.startsOn ?? '',
        ends_on: block?.endsOn ?? start?.endsOn ?? '',
        notes: block?.notes ?? '',
    });
    const started = block !== null && block.startsOn <= today;
    const room =
        form.data.room_ids.length === 1
            ? rooms.find((item) => item.id === form.data.room_ids[0])
            : undefined;
    const roomChoices = rooms.map((item) => ({
        id: item.id,
        label: `${item.number} · ${item.roomTypeName}`,
    }));
    const errors = form.errors as Record<string, string | undefined>;
    const roomError =
        errors.room_ids ??
        Object.entries(errors).find(([key]) =>
            key.startsWith('room_ids.'),
        )?.[1];
    const roomCount = form.data.room_ids.length;
    const bedOptions = (room?.beds ?? []).map((bed) => ({
        value: String(bed.id),
        label: `Bed ${bed.label}`,
    }));

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: onDone };

        if (block) {
            form.put(update.url({ roomBlock: block.id }), options);
        } else {
            form.post(store.url(), options);
        }
    };

    const submitButton = (
        <Button type="submit" disabled={form.processing} focusableWhenDisabled>
            {form.processing && <Spinner data-icon="inline-start" />}
            {block
                ? 'Save changes'
                : roomCount > 1
                  ? `Block ${roomCount} rooms`
                  : 'Block room'}
        </Button>
    );

    const bedField = room?.sellsBeds && (
        <Field data-invalid={!!form.errors.bed_id}>
            <FieldLabel htmlFor="block-bed">Bed</FieldLabel>
            <SearchableSelect
                id="block-bed"
                name="bed_id"
                options={bedOptions}
                placeholder="Whole room"
                value={form.data.bed_id}
                onValueChange={(value) => form.setData('bed_id', value)}
                invalid={!!form.errors.bed_id}
                className="w-full"
            />
            <FieldError>{form.errors.bed_id}</FieldError>
        </Field>
    );

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <FieldGroup>
                {block ? (
                    <Field>
                        <FieldLabel>Room</FieldLabel>
                        <p className="text-sm">
                            {block.roomNumber} · {block.roomTypeName}
                            {block.bedLabel && `, bed ${block.bedLabel}`}
                        </p>
                        <FieldDescription>
                            To block another room or bed, cancel or end this
                            block and create a new one.
                        </FieldDescription>
                    </Field>
                ) : start && roomCount > 1 ? (
                    <Field data-invalid={!!roomError}>
                        <FieldLabel>Rooms</FieldLabel>
                        <p className="text-sm">
                            {rooms.map((item) => item.number).join(', ')}
                        </p>
                        <FieldDescription>
                            Each room is blocked as a whole room. A room with a
                            stay or another block on these nights is skipped.
                        </FieldDescription>
                        <FieldError>{roomError}</FieldError>
                    </Field>
                ) : start ? (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field data-invalid={!!roomError}>
                            <FieldLabel>Room</FieldLabel>
                            <p className="text-sm">
                                {room
                                    ? `${room.number} · ${room.roomTypeName}`
                                    : '—'}
                            </p>
                            <FieldError>{roomError}</FieldError>
                        </Field>
                        {bedField}
                    </div>
                ) : (
                    <>
                        <Field data-invalid={!!roomError}>
                            <FieldLabel htmlFor="block-room_ids">
                                Rooms
                            </FieldLabel>
                            <MultiSelectWithAll
                                id="block-room_ids"
                                name="room_ids"
                                choices={roomChoices}
                                allLabel="All rooms"
                                placeholder="Choose the rooms, e.g. 106, 107"
                                emptyLabel="No matching rooms."
                                value={form.data.room_ids}
                                onValueChange={(value) =>
                                    form.setData((data) => ({
                                        ...data,
                                        room_ids: value,
                                        bed_id: '',
                                    }))
                                }
                                invalid={!!roomError}
                            />
                            {roomCount > 1 && (
                                <FieldDescription>
                                    Each room is blocked as a whole room. A room
                                    with a stay or another block on these nights
                                    is skipped.
                                </FieldDescription>
                            )}
                            <FieldError>{roomError}</FieldError>
                        </Field>
                        {bedField}
                    </>
                )}
                <Field data-invalid={!!form.errors.reason}>
                    <FieldLabel htmlFor="block-reason">Reason</FieldLabel>
                    <EnumSelect
                        id="block-reason"
                        name="reason"
                        options={reasons}
                        value={form.data.reason}
                        onValueChange={(value) =>
                            form.setData(
                                'reason',
                                value as App.Enums.RoomBlockReason,
                            )
                        }
                        aria-invalid={!!form.errors.reason}
                        className="w-full"
                    />
                    <FieldError>{form.errors.reason}</FieldError>
                </Field>
                <Field
                    data-invalid={
                        !!(form.errors.starts_on || form.errors.ends_on)
                    }
                >
                    <FieldLabel htmlFor="block-nights">Nights</FieldLabel>
                    <DateRangePicker
                        id="block-nights"
                        from={form.data.starts_on}
                        to={form.data.ends_on}
                        onChange={(startsOn, endsOn) =>
                            form.setData((data) => ({
                                ...data,
                                starts_on: startsOn,
                                ends_on: endsOn,
                            }))
                        }
                        min={today}
                        fromLocked={started}
                        maxDays={maxNights}
                        months={2}
                        unit="night"
                        placeholder="Pick the first and last night"
                        aria-invalid={
                            !!(form.errors.starts_on || form.errors.ends_on)
                        }
                    />
                    <FieldDescription>
                        {started
                            ? 'This block has started. You can change its last night.'
                            : 'Both nights are blocked. Pick one day for a single night.'}
                    </FieldDescription>
                    <FieldError>
                        {form.errors.starts_on ?? form.errors.ends_on}
                    </FieldError>
                </Field>
                <Field data-invalid={!!form.errors.notes}>
                    <FieldLabel htmlFor="block-notes">Notes</FieldLabel>
                    <Textarea
                        id="block-notes"
                        rows={3}
                        maxLength={500}
                        placeholder="e.g. Air conditioner repair"
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                        aria-invalid={!!form.errors.notes}
                    />
                    <FieldDescription>
                        {form.data.reason === 'other'
                            ? 'Required when the reason is Other.'
                            : 'Optional.'}
                    </FieldDescription>
                    <FieldError>{form.errors.notes}</FieldError>
                </Field>
            </FieldGroup>
            <DialogFooter>
                <DialogClose
                    render={<Button type="button" variant="outline" />}
                >
                    Cancel
                </DialogClose>
                {submitButton}
            </DialogFooter>
        </form>
    );
}
