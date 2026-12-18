import { useEffect, useRef, useState, type RefObject } from 'react';
import { prefersReducedMotion } from './use-reveal';

const STEP_MS = 4500;
const HOLD_AFTER_TOUCH_MS = 8000;

/**
 * Calls `advance` every few seconds while the element can scroll sideways (below `lg`).
 * It waits while the element is off screen, the tab is hidden, the visitor hovers, focuses
 * or swipes it, presses pause, or asks for reduced motion. Call `hold` after a manual move.
 */
export function useAutoplay(
    targetRef: RefObject<HTMLElement | null>,
    advance: () => void,
) {
    const [paused, setPaused] = useState(false);
    const [reducedMotion, setReducedMotion] = useState(true);
    const advanceRef = useRef(advance);
    const visibleRef = useRef(false);
    const hoverRef = useRef(false);
    const holdUntilRef = useRef(0);

    useEffect(() => {
        advanceRef.current = advance;
    });

    function hold() {
        holdUntilRef.current = Date.now() + HOLD_AFTER_TOUCH_MS;
    }

    useEffect(() => {
        const target = targetRef.current;
        const media = window.matchMedia('(prefers-reduced-motion: reduce)');
        const syncMotion = () => setReducedMotion(media.matches);
        syncMotion();
        media.addEventListener('change', syncMotion);

        if (!target) {
            return () => media.removeEventListener('change', syncMotion);
        }

        const observer = new IntersectionObserver(
            ([entry]) => (visibleRef.current = entry.isIntersecting),
            { threshold: 0.5 },
        );
        observer.observe(target);

        const touch = () =>
            (holdUntilRef.current = Date.now() + HOLD_AFTER_TOUCH_MS);
        const enter = () => (hoverRef.current = true);
        const leave = () => (hoverRef.current = false);
        const mouseEnter = (event: PointerEvent) =>
            event.pointerType === 'mouse' && enter();
        const mouseLeave = (event: PointerEvent) =>
            event.pointerType === 'mouse' && leave();

        target.addEventListener('pointerdown', touch);
        target.addEventListener('touchstart', touch, { passive: true });
        target.addEventListener('wheel', touch, { passive: true });
        target.addEventListener('pointerenter', mouseEnter);
        target.addEventListener('pointerleave', mouseLeave);
        target.addEventListener('focusin', enter);
        target.addEventListener('focusout', leave);

        return () => {
            media.removeEventListener('change', syncMotion);
            observer.disconnect();
            target.removeEventListener('pointerdown', touch);
            target.removeEventListener('touchstart', touch);
            target.removeEventListener('wheel', touch);
            target.removeEventListener('pointerenter', mouseEnter);
            target.removeEventListener('pointerleave', mouseLeave);
            target.removeEventListener('focusin', enter);
            target.removeEventListener('focusout', leave);
        };
    }, [targetRef]);

    useEffect(() => {
        if (paused || reducedMotion) {
            return;
        }

        const timer = window.setInterval(() => {
            const target = targetRef.current;

            if (
                !target ||
                target.scrollWidth <= target.clientWidth ||
                !visibleRef.current ||
                document.hidden ||
                hoverRef.current ||
                Date.now() < holdUntilRef.current
            ) {
                return;
            }

            advanceRef.current();
        }, STEP_MS);

        return () => window.clearInterval(timer);
    }, [paused, reducedMotion, targetRef]);

    return {
        paused,
        reducedMotion,
        hold,
        togglePaused: () => setPaused((value) => !value),
    };
}

/** A horizontal snap row of cards that plays card by card with `useAutoplay`. */
export function useRailAutoplay(count: number) {
    const railRef = useRef<HTMLDivElement>(null);
    const [current, setCurrent] = useState(0);
    const currentRef = useRef(0);

    function offsets(rail: HTMLDivElement): number[] {
        const cards = Array.from(rail.children) as HTMLElement[];
        const start = cards[0]?.offsetLeft ?? 0;
        const distance = rail.scrollWidth - rail.clientWidth;

        return cards.map((card) => Math.min(card.offsetLeft - start, distance));
    }

    function go(index: number) {
        const rail = railRef.current;

        if (!rail) {
            return;
        }

        rail.scrollTo({
            left: offsets(rail)[index] ?? 0,
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        });
    }

    const { paused, reducedMotion, hold, togglePaused } = useAutoplay(
        railRef,
        () => go((currentRef.current + 1) % count),
    );

    function followScroll() {
        const rail = railRef.current;

        if (!rail) {
            return;
        }

        const positions = offsets(rail);
        const nearest = positions.reduce(
            (best, left, index) =>
                Math.abs(left - rail.scrollLeft) <
                Math.abs(positions[best] - rail.scrollLeft)
                    ? index
                    : best,
            0,
        );
        currentRef.current = nearest;
        setCurrent(nearest);
    }

    function select(index: number) {
        hold();
        go(index);
    }

    return {
        railRef,
        current,
        paused,
        reducedMotion,
        followScroll,
        select,
        togglePaused,
    };
}
