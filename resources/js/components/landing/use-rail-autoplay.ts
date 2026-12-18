import { useEffect, useRef, useState } from 'react';
import { prefersReducedMotion } from './use-reveal';

const STEP_MS = 4500;
const HOLD_AFTER_TOUCH_MS = 8000;

/**
 * Plays a horizontal snap row card by card while it can scroll (below `lg`).
 * It waits while the row is off screen, the tab is hidden, the visitor hovers, focuses
 * or swipes it, presses pause, or asks for reduced motion.
 */
export function useRailAutoplay(count: number) {
    const railRef = useRef<HTMLDivElement>(null);
    const [current, setCurrent] = useState(0);
    const [paused, setPaused] = useState(false);
    const [reducedMotion, setReducedMotion] = useState(true);
    const currentRef = useRef(0);
    const visibleRef = useRef(false);
    const holdRef = useRef(false);
    const holdUntilRef = useRef(0);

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
        holdUntilRef.current = Date.now() + HOLD_AFTER_TOUCH_MS;
        go(index);
    }

    useEffect(() => {
        const rail = railRef.current;
        const media = window.matchMedia('(prefers-reduced-motion: reduce)');
        const syncMotion = () => setReducedMotion(media.matches);
        syncMotion();
        media.addEventListener('change', syncMotion);

        if (!rail) {
            return () => media.removeEventListener('change', syncMotion);
        }

        const observer = new IntersectionObserver(
            ([entry]) => (visibleRef.current = entry.isIntersecting),
            { threshold: 0.5 },
        );
        observer.observe(rail);

        const touch = () =>
            (holdUntilRef.current = Date.now() + HOLD_AFTER_TOUCH_MS);
        const hold = () => (holdRef.current = true);
        const release = () => (holdRef.current = false);
        const mouseEnter = (event: PointerEvent) =>
            event.pointerType === 'mouse' && hold();
        const mouseLeave = (event: PointerEvent) =>
            event.pointerType === 'mouse' && release();

        rail.addEventListener('pointerdown', touch);
        rail.addEventListener('touchstart', touch, { passive: true });
        rail.addEventListener('wheel', touch, { passive: true });
        rail.addEventListener('pointerenter', mouseEnter);
        rail.addEventListener('pointerleave', mouseLeave);
        rail.addEventListener('focusin', hold);
        rail.addEventListener('focusout', release);

        return () => {
            media.removeEventListener('change', syncMotion);
            observer.disconnect();
            rail.removeEventListener('pointerdown', touch);
            rail.removeEventListener('touchstart', touch);
            rail.removeEventListener('wheel', touch);
            rail.removeEventListener('pointerenter', mouseEnter);
            rail.removeEventListener('pointerleave', mouseLeave);
            rail.removeEventListener('focusin', hold);
            rail.removeEventListener('focusout', release);
        };
    }, []);

    useEffect(() => {
        if (paused || reducedMotion) {
            return;
        }

        const timer = window.setInterval(() => {
            const rail = railRef.current;

            if (
                !rail ||
                rail.scrollWidth <= rail.clientWidth ||
                !visibleRef.current ||
                document.hidden ||
                holdRef.current ||
                Date.now() < holdUntilRef.current
            ) {
                return;
            }

            go((currentRef.current + 1) % count);
        }, STEP_MS);

        return () => window.clearInterval(timer);
    }, [paused, reducedMotion, count]);

    return {
        railRef,
        current,
        paused,
        reducedMotion,
        followScroll,
        select,
        togglePaused: () => setPaused((value) => !value),
    };
}
