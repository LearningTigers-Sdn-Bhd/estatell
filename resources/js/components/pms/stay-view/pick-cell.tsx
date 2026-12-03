import { useRef } from 'react';
import type { PointerEvent } from 'react';

/**
 * An empty room or bed cell that takes a pick. With a mouse, a press starts the pick and holds the pointer, so the drag
 * keeps reporting here while it moves along the row, and the release ends it. A touch or pen tap picks this one night,
 * so the grid still scrolls by touch on a phone.
 */
export function PickCell({
    label,
    onPress,
    onMove,
    onRelease,
    onCancel,
    onTap,
}: {
    label: string;
    onPress: (event: PointerEvent<HTMLButtonElement>) => void;
    onMove: (event: PointerEvent<HTMLButtonElement>) => void;
    onRelease: () => void;
    onCancel: () => void;
    onTap: () => void;
}) {
    const isMouse = useRef(false);

    return (
        <button
            type="button"
            tabIndex={-1}
            aria-label={label}
            className="absolute inset-0 cursor-pointer select-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            onPointerDown={(event) => {
                isMouse.current = event.pointerType === 'mouse';

                if (!isMouse.current || event.button !== 0) {
                    return;
                }

                event.preventDefault();
                event.currentTarget.setPointerCapture(event.pointerId);
                onPress(event);
            }}
            onPointerMove={(event) => isMouse.current && onMove(event)}
            onPointerUp={() => isMouse.current && onRelease()}
            onPointerCancel={onCancel}
            onClick={() => !isMouse.current && onTap()}
        />
    );
}
