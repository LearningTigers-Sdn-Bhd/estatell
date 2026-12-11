import { useCallback, useEffect, useRef } from 'react';
import type { RefObject } from 'react';

/** The same time as the `duration-200` of the label column, so the nights and the names move together. */
const DURATION = 200;

/**
 * Scrolls a box sideways in step with a CSS transition. Returns a function that takes the next position from the
 * current one; a call during a slide starts from where that slide was going, so fast clicks do not drift. It jumps
 * when the user prefers reduced motion.
 */
export function useSlideScroll(
    ref: RefObject<HTMLElement | null>,
): (next: (scrollLeft: number) => number) => void {
    const frame = useRef(0);
    const target = useRef<number | null>(null);

    useEffect(() => () => cancelAnimationFrame(frame.current), []);

    return useCallback(
        (next) => {
            const box = ref.current;

            if (!box) {
                return;
            }

            cancelAnimationFrame(frame.current);

            const from = box.scrollLeft;
            const to = Math.min(
                next(target.current ?? from),
                box.scrollWidth - box.clientWidth,
            );

            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                box.scrollLeft = to;

                return;
            }

            target.current = to;

            let start: number | null = null;
            const step = (now: number) => {
                start ??= now;

                const progress = Math.min(1, (now - start) / DURATION);
                const eased = 1 - (1 - progress) ** 2;

                box.scrollLeft = from + (to - from) * eased;

                if (progress < 1) {
                    frame.current = requestAnimationFrame(step);
                } else {
                    target.current = null;
                }
            };

            frame.current = requestAnimationFrame(step);
        },
        [ref],
    );
}
