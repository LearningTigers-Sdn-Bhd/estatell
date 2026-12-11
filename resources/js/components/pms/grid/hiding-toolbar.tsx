import { useLayoutEffect, useRef, useState } from 'react';
import type { PointerEvent, ReactNode, UIEvent } from 'react';
import { useScreenSize } from '@/hooks/use-screen-size';
import { cn } from '@/lib/utils';
import { nextHiding } from './toolbar-hiding';
import type { HidingState } from './toolbar-hiding';

/** The trigger of an open menu or picker, but not of a hover card or tooltip. */
const OPEN_MENU = '[data-popup-open][aria-expanded="true"]';

/** The height the grid gets when all that is above it on the page hides. */
function heightAbove(grid: HTMLElement): number {
    const page = grid.closest('main');

    return page === null
        ? 0
        : grid.getBoundingClientRect().top - page.getBoundingClientRect().top;
}

/**
 * The toolbar above a grid. On a phone or tablet it hides while the grid scrolls down and comes back on a slight scroll
 * up (`nextHiding`). It stays while a menu is open, while the keyboard is in it and during a drag on the grid.
 *
 * A page with more above the grid, such as tabs, hides it with `has-data-toolbar-hidden:` on an element around both.
 *
 * The grid changes height once, then slides to its place as one layer, so no frame of the slide lays out the rows.
 */
export function HidingToolbar({
    toolbar,
    children,
}: {
    toolbar: ReactNode;
    children: ReactNode;
}) {
    const enabled = useScreenSize() !== 'desktop';
    const [scrolledAway, setScrolledAway] = useState(false);
    const hidden = enabled && scrolledAway;
    const toolbarRef = useRef<HTMLDivElement>(null);
    const gridRef = useRef<HTMLDivElement>(null);
    const scrollRef = useRef<HidingState | null>(null);
    const dragging = useRef(false);
    // Where the grid was before the toolbar changed, so it can slide from there.
    const slideFrom = useRef<number | null>(null);

    useLayoutEffect(() => {
        const grid = gridRef.current;
        const from = slideFrom.current;

        slideFrom.current = null;

        if (
            grid === null ||
            from === null ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        const moved = from - grid.getBoundingClientRect().top;

        grid.animate(
            [
                { transform: `translateY(${moved}px)` },
                { transform: 'translateY(0)' },
            ],
            { duration: 200, easing: 'ease-out' },
        );
    }, [hidden]);

    const apply = (next: HidingState) => {
        scrollRef.current = next;

        if (next.hidden !== hidden) {
            slideFrom.current =
                gridRef.current?.getBoundingClientRect().top ?? null;
        }

        setScrolledAway(next.hidden);
    };

    const onScroll = (event: UIEvent<HTMLDivElement>) => {
        const box = event.target as HTMLElement;
        const bar = toolbarRef.current;
        const grid = gridRef.current;

        if (
            bar === null ||
            grid === null ||
            box.getAttribute('role') !== 'grid'
        ) {
            return;
        }

        const at = {
            top: box.scrollTop,
            left: box.scrollLeft,
            height: box.clientHeight,
            contentHeight: box.scrollHeight,
        };
        const before = scrollRef.current ?? {
            ...at,
            top: 0,
            left: 0,
            turn: 0,
            hidden: false,
        };
        const next = nextHiding(before, at, heightAbove(grid));
        const held =
            !enabled ||
            dragging.current ||
            bar.querySelector(`${OPEN_MENU}, :focus-visible`) !== null ||
            grid.querySelector(OPEN_MENU) !== null;

        if (held) {
            next.hidden = enabled && before.hidden;
            next.turn = next.top;
        }

        apply(next);
    };

    // A finger that scrolls ends its pointer at once (pointercancel). One that stays down is a drag on the grid.
    const onPointerDown = (event: PointerEvent<HTMLDivElement>) => {
        // The scrollbar belongs to the box itself.
        dragging.current =
            (event.target as HTMLElement).getAttribute('role') !== 'grid';

        if (!dragging.current) {
            return;
        }

        const end = () => {
            dragging.current = false;
            window.removeEventListener('pointerup', end, true);
            window.removeEventListener('pointercancel', end, true);

            // A drag can scroll the grid to its first row, where the toolbar shows again.
            if (scrollRef.current?.hidden) {
                apply(nextHiding(scrollRef.current, scrollRef.current, 0));
            }
        };

        window.addEventListener('pointerup', end, true);
        window.addEventListener('pointercancel', end, true);
    };

    return (
        <div
            data-toolbar-hidden={hidden || undefined}
            className="flex min-h-0 flex-1 flex-col gap-4"
        >
            {/* Out of the flow but still laid out while hidden, so it keeps its height and sideways scroll. */}
            <div
                ref={toolbarRef}
                inert={hidden}
                className={cn(hidden && 'invisible absolute inset-x-0')}
            >
                {toolbar}
            </div>
            <div
                ref={gridRef}
                className="relative flex min-h-0 flex-1 flex-col"
                onScrollCapture={onScroll}
                onPointerDownCapture={onPointerDown}
            >
                {children}
            </div>
        </div>
    );
}
