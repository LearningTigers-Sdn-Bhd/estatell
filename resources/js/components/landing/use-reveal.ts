import { useLayoutEffect, useRef } from 'react';

const WELCOME_MS = 1850;

export function prefersReducedMotion(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/** The welcome curtain plays once per page load unless the visitor asks for reduced motion. */
export function playsWelcome(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.location.pathname === '/' &&
        !prefersReducedMotion()
    );
}

function useReveal<T extends HTMLElement>(
    pick: (root: T) => HTMLElement[],
    stepMs: number,
    delayMs: number,
    hidden: string,
) {
    const ref = useRef<T>(null);

    useLayoutEffect(() => {
        const root = ref.current;

        if (!root || prefersReducedMotion()) {
            return;
        }

        const targets = pick(root);
        const hide = hidden.split(' ');
        const motion = [
            'transition-[opacity,translate]',
            'duration-500',
            'ease-out',
        ];

        if (targets.length === 0) {
            return;
        }

        targets.forEach((target) => target.classList.add(...hide, ...motion));

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting) {
                    return;
                }

                targets.forEach((target, index) => {
                    target.style.transitionDelay = `${delayMs + index * stepMs}ms`;
                    target.classList.remove(...hide);
                });
                observer.disconnect();
            },
            { rootMargin: '0px 0px -12% 0px' },
        );

        observer.observe(root);

        return () => {
            observer.disconnect();
            targets.forEach((target) => {
                target.classList.remove(...hide, ...motion);
                target.style.transitionDelay = '';
            });
        };
        // The refs and options are constants per call site.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return ref;
}

/** Fade and lift one block as it scrolls into view. `delay` is in milliseconds. */
export function useScrollReveal(delay = 0) {
    return useReveal<HTMLDivElement>(
        (root) => [root],
        0,
        delay,
        'opacity-0 translate-y-4',
    );
}

/** Fade and lift every `selector` child in turn. `stagger` is in seconds. */
export function useStaggerReveal(
    stagger = 0.06,
    selector = '[data-stagger]',
    hidden = 'opacity-0 translate-y-3',
) {
    return useReveal<HTMLDivElement>(
        (root) => Array.from(root.querySelectorAll<HTMLElement>(selector)),
        stagger * 1000,
        0,
        hidden,
    );
}

/**
 * Tie a `[data-rise]` child to the scroll: it rises into place as the box scrolls into view and sinks back as the box
 * scrolls out. Put `overflow-hidden` on the box, and use it for the last thing on a page.
 */
export function useScrollRise() {
    const ref = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        const box = ref.current;
        const target = box?.querySelector<HTMLElement>('[data-rise]');

        if (!box || !target || prefersReducedMotion()) {
            return;
        }

        const motion = ['transition-[translate]', 'duration-500', 'ease-out'];
        let frame = 0;

        const update = () => {
            frame = 0;
            const { top, height } = box.getBoundingClientRect();
            // Done just before the page ends, so a phone's moving address bar cannot leave it half way.
            const shown = (window.innerHeight - top) / (height * 0.9);
            const left = 1 - Math.min(Math.max(shown, 0), 1);
            target.style.translate = `0 ${left * 100}%`;
        };
        const schedule = () => {
            frame ||= requestAnimationFrame(update);
        };

        update();
        target.classList.add(...motion);
        window.addEventListener('scroll', schedule, { passive: true });
        window.addEventListener('resize', schedule);

        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener('scroll', schedule);
            window.removeEventListener('resize', schedule);
            target.classList.remove(...motion);
            target.style.translate = '';
        };
    }, []);

    return ref;
}

const settle = 'cubic-bezier(0.2, 0.8, 0.2, 1)';

/**
 * Fill calendar bookings from left to right, row by row, the first time the calendar scrolls into view. Each child of
 * the ref is a row and each link in it a booking. When the rows sit side by side, only the first one plays.
 */
export function useBookingsFill() {
    const ref = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        const calendar = ref.current;

        if (!calendar || prefersReducedMotion()) {
            return;
        }

        const sideBySide = calendar.scrollWidth > calendar.clientWidth;
        const rows = Array.from(calendar.children).slice(
            0,
            sideBySide ? 1 : undefined,
        );
        const animations = rows.flatMap((row, rowIndex) =>
            Array.from(row.querySelectorAll('a')).flatMap((booking, index) => {
                const delay = rowIndex * 120 + index * 80;

                return [
                    booking.animate(
                        [
                            { clipPath: 'inset(0 100% 0 0 round 0.625rem)' },
                            { clipPath: 'inset(0 0 0 0 round 0.625rem)' },
                        ],
                        {
                            duration: 450,
                            delay,
                            easing: settle,
                            fill: 'backwards',
                        },
                    ),
                    ...Array.from(booking.children).map((part) =>
                        part.animate([{ opacity: 0 }, { opacity: 1 }], {
                            duration: 250,
                            delay: delay + 200,
                            fill: 'backwards',
                        }),
                    ),
                ];
            }),
        );

        // Paused at the start, the bookings stay hidden until the calendar is in view.
        animations.forEach((animation) => animation.pause());

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting) {
                    return;
                }

                animations.forEach((animation) => animation.play());
                observer.disconnect();
            },
            { threshold: 0.3 },
        );

        observer.observe(calendar);

        return () => {
            observer.disconnect();
            animations.forEach((animation) => animation.cancel());
        };
    }, []);

    return ref;
}

/** Slide the links of `row` in one after another: from the right for 1, from the left for -1. */
export function slideBookingsIn(row: Element, direction: 1 | -1) {
    if (prefersReducedMotion()) {
        return;
    }

    row.querySelectorAll('a').forEach((booking, index) =>
        booking.animate(
            [
                { opacity: 0, translate: `${direction * 3}rem 0` },
                { opacity: 1, translate: '0 0' },
            ],
            {
                duration: 350,
                delay: 80 + index * 60,
                easing: settle,
                fill: 'backwards',
            },
        ),
    );
}

/** Staged entrance of the hero copy, stats and illustration. Waits for the welcome curtain when it plays. */
export function useHeroTimeline() {
    const ref = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        const root = ref.current;

        if (!root || prefersReducedMotion()) {
            return;
        }

        const base = playsWelcome() ? WELCOME_MS : 0;
        const steps: [string, number, string][] = [
            ['[data-hero-eyebrow]', 150, 'opacity-0 translate-y-2'],
            ['[data-hero-headline]', 300, 'opacity-0 translate-y-6'],
            ['[data-hero-lede]', 700, 'opacity-0 translate-y-3'],
            ['[data-hero-cta] > a', 950, 'opacity-0 translate-y-3'],
            ['[data-hero-stats] > div', 1150, 'opacity-0 translate-y-4'],
            ['.hotel-foundation', 200, 'opacity-0 translate-y-6'],
            ['.hotel-floor', 400, 'opacity-0 translate-y-7'],
            ['.hotel-note', 1300, 'opacity-0 translate-y-2'],
        ];
        const motion = [
            'transition-[opacity,translate]',
            'duration-700',
            'ease-out',
        ];
        const applied: HTMLElement[] = [];

        steps.forEach(([selector, at, hidden]) => {
            const hide = hidden.split(' ');

            root.parentElement
                ?.querySelectorAll<HTMLElement>(selector)
                .forEach((target, index) => {
                    target.classList.add(...hide, ...motion);
                    target.style.transitionDelay = `${base + at + index * 150}ms`;
                    applied.push(target);
                    requestAnimationFrame(() =>
                        requestAnimationFrame(() =>
                            target.classList.remove(...hide),
                        ),
                    );
                });
        });

        return () =>
            applied.forEach((target) => {
                target.classList.remove('opacity-0', ...motion);
                target.style.transitionDelay = '';
            });
    }, []);

    return ref;
}
