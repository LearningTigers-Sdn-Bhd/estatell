import {
    Combobox,
    ComboboxChip,
    ComboboxChips,
    ComboboxChipsInput,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxItem,
    ComboboxList,
    ComboboxValue,
    useComboboxAnchor,
} from '@/components/ui/combobox';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';

type Room = App.Data.OwnerStatements.OwnerStatementRoomOptionData;

function roomLabel(room: Room) {
    return `${room.number} · ${room.roomTypeName}`;
}

export function PropertyCostRoomPicker({
    rooms,
    roomIds,
    error,
    onChange,
}: {
    rooms: Room[];
    roomIds: number[];
    error?: string;
    onChange: (roomIds: number[]) => void;
}) {
    const anchor = useComboboxAnchor();

    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor="property-cost-units">Units</FieldLabel>
            <Combobox
                name="room_ids"
                multiple
                items={rooms}
                value={rooms.filter((room) => roomIds.includes(room.id))}
                onValueChange={(selected: Room[]) =>
                    onChange(selected.map((room) => room.id))
                }
                itemToStringLabel={roomLabel}
                itemToStringValue={(room: Room) => String(room.id)}
                isItemEqualToValue={(room: Room, selected: Room) =>
                    room.id === selected.id
                }
            >
                <ComboboxChips ref={anchor}>
                    <ComboboxValue>
                        {(selected: Room[]) =>
                            selected.map((room) => (
                                <ComboboxChip
                                    key={room.id}
                                    aria-label={roomLabel(room)}
                                >
                                    {room.number}
                                </ComboboxChip>
                            ))
                        }
                    </ComboboxValue>
                    <ComboboxChipsInput
                        id="property-cost-units"
                        placeholder="Search units"
                        aria-invalid={!!error}
                    />
                </ComboboxChips>
                <ComboboxContent anchor={anchor}>
                    <ComboboxEmpty>No units found.</ComboboxEmpty>
                    <ComboboxList>
                        {(room: Room) => (
                            <ComboboxItem key={room.id} value={room}>
                                {roomLabel(room)}
                            </ComboboxItem>
                        )}
                    </ComboboxList>
                </ComboboxContent>
            </Combobox>
            <FieldError>{error}</FieldError>
        </Field>
    );
}
