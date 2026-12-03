import { useRef, useState } from 'react';
import type { PointerEvent } from 'react';
import { HoverCard, HoverCardTrigger } from '@/components/ui/hover-card';
import { cn } from '@/lib/utils';
import { BlockHoverCard } from './bar-hover-card';
import { barBox, type Bar } from './project-bars';

/** What a block bar does when staff may unblock it: a mouse press, drag and release, or a touch tap. */
export type BlockBarPick = {
    onPress: (event: PointerEvent<HTMLDivElement>) => void;
    onMove: (event: PointerEvent<HTMLDivElement>) => void;
    onRelease: () => void;
    onCancel: () => void;
    onTap: () => void;
};

/**
 * A room or bed taken out of sale, drawn as a hatched bar with its reason. With `pick` (staff with `rooms.block`) a
 * click unblocks the whole block from today and a drag along it picks nights; the mouse press holds the pointer so the
 * drag keeps reporting here. The hover card stays closed during a drag.
 */
export function BlockBar({
    bar,
    block,
    room,
    reason,
    labelWidth,
    columnWidth,
    pick,
    dragging = false,
}: {
    bar: Bar;
    block: App.Data.StayView.BlockData | undefined;
    /** The row the bar is in, when it is on screen. */
    room: App.Data.StayView.RoomRowData | undefined;
    reason: string;
    labelWidth: number;
    columnWidth: number;
    pick?: BlockBarPick;
    dragging?: boolean;
}) {
    const [cardOpen, setCardOpen] = useState(false);
    const isMouse = useRef(false);

    return (
        <HoverCard
            open={cardOpen && !dragging}
            onOpenChange={(open) => setCardOpen(open)}
        >
            <HoverCardTrigger
                delay={300}
                render={
                    <div
                        role={pick ? 'button' : 'img'}
                        aria-label={
                            pick
                                ? `Blocked, ${reason}. Unblock`
                                : `Blocked, ${reason}`
                        }
                        className={cn(
                            'pointer-events-auto absolute inset-y-0 flex items-center overflow-hidden border border-border bg-background bg-[repeating-linear-gradient(135deg,transparent_0_6px,var(--color-border)_6px_12px)] px-2 text-xs text-muted-foreground',
                            pick && 'cursor-pointer select-none',
                            bar.openStart && 'border-l-0',
                            bar.openEnd && 'border-r-0',
                        )}
                        style={barBox(bar, labelWidth, columnWidth)}
                        {...(pick
                            ? {
                                  onPointerDown: (
                                      event: PointerEvent<HTMLDivElement>,
                                  ) => {
                                      isMouse.current =
                                          event.pointerType === 'mouse';

                                      if (
                                          !isMouse.current ||
                                          event.button !== 0
                                      ) {
                                          return;
                                      }

                                      event.preventDefault();
                                      event.currentTarget.setPointerCapture(
                                          event.pointerId,
                                      );
                                      pick.onPress(event);
                                  },
                                  onPointerMove: (
                                      event: PointerEvent<HTMLDivElement>,
                                  ) => isMouse.current && pick.onMove(event),
                                  onPointerUp: () =>
                                      isMouse.current && pick.onRelease(),
                                  onPointerCancel: pick.onCancel,
                                  onClick: () =>
                                      !isMouse.current && pick.onTap(),
                              }
                            : {})}
                    />
                }
            >
                <span className="truncate bg-background/80 px-1">{reason}</span>
            </HoverCardTrigger>
            <BlockHoverCard block={block} reason={reason} room={room} />
        </HoverCard>
    );
}
