import { useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { menuIcons } from './menu-icons';
import {
    menuGroups,
    otherServices,
    type MenuGroup,
    type Service,
} from './services';
import { Container } from './ui';
import { useAutoplay } from './use-rail-autoplay';
import {
    prefersReducedMotion,
    slideBookingsIn,
    useBookingsFill,
} from './use-reveal';
import { cn } from '@/lib/utils';

const cardColors: Record<MenuGroup, string> = {
    sell: 'bg-services-sell',
    run: 'bg-services-run',
    guests: 'bg-services-guests',
};

/** Where the cards of a row with free days start, so the rows look like bookings and not like a table. */
const looseStarts: Record<MenuGroup, string[]> = {
    sell: ['lg:col-start-1', 'lg:col-start-4', 'lg:col-start-8'],
    run: ['lg:col-start-2', 'lg:col-start-5', 'lg:col-start-8'],
    guests: ['lg:col-start-1', 'lg:col-start-6', 'lg:col-start-9'],
};

const pagerButton =
    'flex size-11 shrink-0 items-center justify-center rounded-full border border-services-line transition-colors hover:bg-foreground hover:text-footer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-foreground motion-reduce:transition-none';

function DayLines() {
    return (
        <div
            aria-hidden="true"
            className="absolute inset-0 hidden grid-cols-12 lg:grid"
        >
            {Array.from({ length: 12 }, (_, day) => (
                <span key={day} className="border-l border-services-line" />
            ))}
        </div>
    );
}

/** The other services as bookings on a calendar. Below `lg` it shows one group at a time. */
export function MoreServices({ service }: { service: Service }) {
    const others = otherServices(service);
    const trackRef = useBookingsFill();
    // The group a button is scrolling to. The label ignores the groups passed on the way.
    const targetRef = useRef<number | null>(null);
    const [current, setCurrent] = useState(0);
    const last = menuGroups.length - 1;

    const move = (step: 1 | -1) => {
        const track = trackRef.current;

        if (!track) {
            return;
        }

        const next = (current + step + menuGroups.length) % menuGroups.length;
        targetRef.current = next;
        setCurrent(next);
        track.scrollTo({
            left: ((track.scrollWidth - track.clientWidth) * next) / last,
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
        });
        slideBookingsIn(track.children[next], step);
    };

    const { paused, reducedMotion, hold, togglePaused } = useAutoplay(
        trackRef,
        () => move(1),
    );

    const moveByHand = (step: 1 | -1) => {
        hold();
        move(step);
    };

    const followScroll = () => {
        const track = trackRef.current;
        const distance = track ? track.scrollWidth - track.clientWidth : 0;

        if (!track || distance <= 0) {
            return;
        }

        const shown = Math.round((track.scrollLeft / distance) * last);

        if (targetRef.current === null) {
            setCurrent(shown);
        } else if (targetRef.current === shown) {
            targetRef.current = null;
        }
    };

    return (
        <section
            aria-labelledby="more-heading"
            className="dark bg-services py-16 text-foreground sm:py-20 lg:py-28"
        >
            <Container>
                <h2
                    id="more-heading"
                    className="text-3xl leading-none font-medium tracking-tight sm:text-4xl"
                >
                    More Estatell services
                </h2>

                <div className="mt-5 flex items-center justify-between gap-4 border-b border-services-line pb-3 lg:hidden">
                    <button
                        type="button"
                        aria-label="Previous group"
                        onClick={() => moveByHand(-1)}
                        className={pagerButton}
                    >
                        <ChevronLeft className="size-5" aria-hidden="true" />
                    </button>
                    <div className="flex items-center gap-1">
                        <p
                            aria-live={
                                paused || reducedMotion ? 'polite' : 'off'
                            }
                            className="text-lg font-medium"
                        >
                            {menuGroups[current].label}
                        </p>
                        {!reducedMotion && (
                            <button
                                type="button"
                                onClick={togglePaused}
                                aria-label={
                                    paused
                                        ? 'Play service groups'
                                        : 'Pause service groups'
                                }
                                className="inline-flex size-11 items-center justify-center text-foreground/70 hover:text-foreground"
                            >
                                {paused ? (
                                    <Play
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <Pause
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                            </button>
                        )}
                    </div>
                    <button
                        type="button"
                        aria-label="Next group"
                        onClick={() => moveByHand(1)}
                        className={pagerButton}
                    >
                        <ChevronRight className="size-5" aria-hidden="true" />
                    </button>
                </div>

                <div
                    ref={trackRef}
                    onScroll={followScroll}
                    onPointerDown={() => {
                        targetRef.current = null;
                    }}
                    className="relative mt-4 flex snap-x snap-mandatory [scrollbar-width:none] items-start gap-5 overflow-x-auto lg:mt-8 lg:block lg:overflow-visible lg:border-t lg:border-services-line"
                >
                    {menuGroups.map((group) => {
                        const items = others.filter(
                            ({ menu }) => menu.group === group.key,
                        );

                        return (
                            <div
                                key={group.key}
                                className="relative w-full shrink-0 snap-start max-lg:overflow-x-clip lg:grid lg:grid-cols-[6.75rem_1fr] lg:items-center lg:border-b lg:border-services-line"
                            >
                                <h3 className="text-sm font-medium text-foreground/85 max-lg:sr-only">
                                    {group.label}
                                </h3>
                                <div className="relative">
                                    <DayLines />
                                    <ul className="relative grid gap-2 sm:grid-cols-2 lg:grid-cols-12 lg:gap-x-0 lg:py-3.5">
                                        {items.map((item, index) => {
                                            const Icon =
                                                menuIcons[item.menu.icon];

                                            return (
                                                <li
                                                    key={item.slug}
                                                    className={cn(
                                                        'lg:col-span-3 lg:px-1',
                                                        items.length < 4 &&
                                                            looseStarts[
                                                                group.key
                                                            ][index],
                                                    )}
                                                >
                                                    <a
                                                        href={`/services/${item.slug}`}
                                                        className={cn(
                                                            'flex h-full items-center gap-3.5 rounded-lg px-3.5 py-3 text-footer transition-colors hover:bg-foreground focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-footer motion-reduce:transition-none lg:gap-2 lg:px-2.5',
                                                            cardColors[
                                                                group.key
                                                            ],
                                                        )}
                                                    >
                                                        <Icon
                                                            className="size-5 shrink-0"
                                                            strokeWidth={1.75}
                                                            aria-hidden="true"
                                                        />
                                                        <span className="min-w-0">
                                                            <span className="block text-lg leading-tight font-medium tracking-tight">
                                                                {item.name}
                                                            </span>
                                                            <span className="mt-0.5 block text-sm leading-snug tracking-tight">
                                                                {item.menu.line}
                                                            </span>
                                                        </span>
                                                    </a>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </Container>
        </section>
    );
}

/** The services picked for one kind of property, as a single calendar row of larger cards. */
export function RecommendedServices({
    title,
    services,
}: {
    title: string;
    services: Service[];
}) {
    const rowRef = useBookingsFill();

    return (
        <section
            aria-labelledby="services-heading"
            className="dark bg-services py-12 text-foreground sm:py-16 lg:py-24"
        >
            <Container>
                <h2
                    id="services-heading"
                    className="max-w-lg text-3xl leading-tight font-medium tracking-tight text-balance sm:text-4xl"
                >
                    {title}
                </h2>
                <div
                    ref={rowRef}
                    className="relative mt-5 border-t border-services-line pt-4 lg:mt-12 lg:border-r lg:border-b lg:py-4"
                >
                    <DayLines />
                    <ul className="relative grid gap-2 sm:grid-cols-2 lg:grid-cols-4 lg:gap-0">
                        {services.map((item) => {
                            const Icon = menuIcons[item.menu.icon];

                            return (
                                <li key={item.slug} className="lg:px-1">
                                    <a
                                        href={`/services/${item.slug}`}
                                        className={cn(
                                            'flex h-full items-center gap-3.5 rounded-lg px-3.5 py-3 text-footer transition-colors hover:bg-foreground focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-footer motion-reduce:transition-none lg:min-h-64 lg:flex-col lg:items-start lg:justify-between lg:p-5',
                                            cardColors[item.menu.group],
                                        )}
                                    >
                                        <Icon
                                            className="size-5 shrink-0 lg:size-8"
                                            strokeWidth={1.75}
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0">
                                            <span className="block text-lg leading-tight font-medium tracking-tight lg:text-2xl lg:leading-tight">
                                                {item.name}
                                            </span>
                                            <span className="mt-0.5 block text-sm leading-snug lg:mt-1.5">
                                                {item.blurb}
                                            </span>
                                        </span>
                                    </a>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            </Container>
        </section>
    );
}
