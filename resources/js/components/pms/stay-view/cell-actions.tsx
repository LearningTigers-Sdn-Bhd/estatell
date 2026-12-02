import { router } from '@inertiajs/react';
import { Ban, Plus } from 'lucide-react';
import { useMemo } from 'react';
import { RoomBlockForm } from '@/components/pms/room-block-form';
import type { RoomBlockStart } from '@/components/pms/room-block-form';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { newMethod } from '@/routes/reservations';
import type { CellAction } from './bookable-cell';
import { placeLabel } from './stay-places';

type Room = App.Data.StayView.RoomRowData;

/** The room or bed and nights staff chose to block: from `date` to `lastNight`, or that night alone. */
export type BlockCell = { room: Room; date: string; lastNight?: string };

/** The name of a cell's room or bed for a screen reader. */
export function cellName(room: Room): string {
    return room.bedId === null ? `Room ${room.roomNumber}` : placeLabel(room);
}

/**
 * Opens the booking form for a room or bed on a night. `back` names the view that opens it, and the view's own query
 * string goes along so the form can link back to it. A `departure` from nights picked by a drag goes along too;
 * without one the form takes the next day.
 */
export function openBooking(
    room: Room,
    date: string,
    back: 'timeline' | 'rooms' = 'timeline',
    departure?: string,
) {
    router.visit(
        newMethod.url(undefined, {
            query: {
                arrival: date,
                ...(departure ? { departure } : {}),
                ...(room.bedId === null
                    ? { room: room.roomId }
                    : { bed: room.bedId }),
                // The view keeps its date or window and filters in the address, so the form can link back to it.
                back,
                back_query: globalThis.location.search.replace(/^\?/, ''),
            },
        }),
    );
}

/**
 * The cell menu of picked nights, at the pick's outline: one night for a click, more for a drag along a row. It is
 * titled with the pick and lists the actions the user may take. New booking opens the booking form with the first night
 * as the arrival and the night after the last as the departure. Block room hands the nights to `onBlock`.
 */
export function PickMenu({
    title,
    actions,
    onAction,
    onClose,
}: {
    title: string;
    actions: CellAction[];
    onAction: (action: CellAction) => void;
    onClose: () => void;
}) {
    return (
        <DropdownMenu open onOpenChange={(open) => !open && onClose()}>
            <DropdownMenuTrigger
                render={<span aria-hidden className="absolute inset-0" />}
            />
            <DropdownMenuContent className="w-auto min-w-44">
                <DropdownMenuGroup>
                    <DropdownMenuLabel>{title}</DropdownMenuLabel>
                    {actions.map((action) => (
                        <DropdownMenuItem
                            key={action}
                            onClick={() => onAction(action)}
                        >
                            {action === 'booking' ? <Plus /> : <Ban />}
                            {action === 'booking'
                                ? 'New booking'
                                : 'Block room'}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * The Block room Dialog of the Timeline. The room is fixed to the cell's room, and a bed row starts on its bed. The
 * room and its beds come from the loaded rows, so opening it makes no request.
 */
export function BlockRoomDialog({
    cell,
    rooms,
    reasons,
    today,
    maxNights,
    onClose,
}: {
    cell: BlockCell | null;
    rooms: Room[];
    reasons: { value: string; label: string }[];
    today: string;
    maxNights: number;
    onClose: () => void;
}) {
    const blockRoom = useMemo((): App.Data.Rooms.RoomBlockRoomData | null => {
        if (cell === null) {
            return null;
        }

        const beds = rooms.filter(
            (row) => row.roomId === cell.room.roomId && row.bedId !== null,
        );

        return {
            id: cell.room.roomId,
            number: cell.room.roomNumber,
            roomTypeName: cell.room.roomTypeName,
            roomGroupId: cell.room.roomGroupId,
            sellsBeds: cell.room.sellUnit === 'bed',
            beds: beds.map((row) => ({
                id: row.bedId as number,
                roomId: row.roomId,
                label: row.label,
                archived: false,
            })),
        };
    }, [cell, rooms]);
    const start: RoomBlockStart | undefined = cell
        ? {
              roomId: cell.room.roomId,
              bedId: cell.room.bedId,
              startsOn: cell.date,
              endsOn: cell.lastNight ?? cell.date,
          }
        : undefined;

    return (
        <Dialog
            open={cell !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="max-w-full max-md:top-auto max-md:bottom-0 max-md:translate-y-0 max-md:rounded-b-none sm:max-w-none md:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Block room</DialogTitle>
                    <DialogDescription>
                        A blocked room or bed cannot be sold for these nights.
                    </DialogDescription>
                </DialogHeader>
                {cell && blockRoom && (
                    <RoomBlockForm
                        key={`${cell.room.key}|${cell.date}|${cell.lastNight ?? ''}`}
                        block={null}
                        start={start}
                        rooms={[blockRoom]}
                        reasons={reasons}
                        today={today}
                        maxNights={maxNights}
                        onDone={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
