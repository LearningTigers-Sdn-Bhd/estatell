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

/**
 * The rooms or bed and nights staff chose to block: from `date` to `lastNight`, or that night alone. Several rows are
 * whole rooms only, because a block takes several rooms or one bed.
 */
export type BlockCell = { rooms: Room[]; date: string; lastNight?: string };

/** The name of a cell's room or bed for a screen reader. */
export function cellName(room: Room): string {
    return room.bedId === null ? `Room ${room.roomNumber}` : placeLabel(room);
}

/**
 * Opens the booking form for picked rooms and beds, arriving on `date`. The form makes one line per room and one per
 * room type of the beds. A `departure` from picked nights goes along; without one the form takes the next day. `back`
 * names the view that opens it, and the view's own query string goes along so the form can link back to it.
 */
export function openBooking(
    rooms: Room[],
    date: string,
    departure?: string,
    back: 'timeline' | 'rooms' = 'timeline',
) {
    const roomIds = rooms
        .filter((room) => room.bedId === null)
        .map((room) => room.roomId);
    const bedIds = rooms.flatMap((room) =>
        room.bedId === null ? [] : [room.bedId],
    );

    router.visit(
        newMethod.url(undefined, {
            query: {
                arrival: date,
                ...(departure ? { departure } : {}),
                ...(roomIds.length > 0 ? { rooms: roomIds } : {}),
                ...(bedIds.length > 0 ? { beds: bedIds } : {}),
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
                render={
                    <button
                        type="button"
                        aria-hidden
                        tabIndex={-1}
                        className="absolute inset-0"
                    />
                }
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
 * The Block room Dialog of the Timeline. The rooms are fixed to the picked rooms, and a bed row starts on its bed. The
 * rooms and their beds come from the loaded rows, so opening it makes no request.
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
    const blockRooms = useMemo((): App.Data.Rooms.RoomBlockRoomData[] => {
        if (cell === null) {
            return [];
        }

        return cell.rooms.map((picked) => {
            const beds = rooms.filter(
                (row) => row.roomId === picked.roomId && row.bedId !== null,
            );

            return {
                id: picked.roomId,
                number: picked.roomNumber,
                roomTypeName: picked.roomTypeName,
                roomGroupId: picked.roomGroupId,
                sellsBeds: picked.sellUnit === 'bed',
                beds: beds.map((row) => ({
                    id: row.bedId as number,
                    roomId: row.roomId,
                    label: row.label,
                    archived: false,
                })),
            };
        });
    }, [cell, rooms]);
    const start: RoomBlockStart | undefined = cell
        ? {
              roomIds: cell.rooms.map((picked) => picked.roomId),
              bedId: cell.rooms.length === 1 ? cell.rooms[0].bedId : null,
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
                {cell && blockRooms.length > 0 && (
                    <RoomBlockForm
                        key={`${cell.rooms.map((picked) => picked.key).join(',')}|${cell.date}|${cell.lastNight ?? ''}`}
                        block={null}
                        start={start}
                        rooms={blockRooms}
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
