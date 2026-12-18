import {
    ArrowUp,
    Check,
    MessageCircle,
    Phone,
    Pause,
    Play,
} from 'lucide-react';
import { LandingAccordion } from './accordion';
import { Container } from './ui';
import { useScrollReveal } from './use-reveal';
import { usePreviewPlayback } from './use-preview-playback';

const features = [
    {
        title: 'Guest engagement',
        body: 'Pre-stay reminder, pre-check-in message, welcome on check-in day, mid-stay check-in, checkout reminder, post-stay review request and a loyalty offer to bring guests back.',
        messages: [
            {
                from: 'Hotel',
                time: '10:00 am',
                text: 'Hi Sarah, your stay starts tomorrow. Complete pre-check-in before you arrive and spend less time at the desk.',
            },
            {
                from: 'Guest',
                time: '10:12 am',
                text: 'All done. Looking forward to our stay!',
            },
            {
                from: 'Event',
                time: '10:12 am',
                text: 'Pre-check-in complete',
            },
            {
                from: 'Hotel',
                time: '10:12 am',
                text: 'We look forward to welcoming you. Check-in starts at 3 pm.',
            },
        ],
    },
    {
        title: 'AI Concierge Q&A',
        body: 'Wi-Fi, room facilities, parking availability, hotel policies, check-in times and safety answers, instantly, at any hour.',
        messages: [
            {
                from: 'Guest',
                time: '11:48 pm',
                text: 'Hi! Is there parking, and what time is breakfast?',
            },
            {
                from: 'Hotel',
                time: '11:48 pm',
                text: 'Guest parking is beside the lobby. Breakfast is served from 7 to 10 am in the ground-floor restaurant.',
            },
            {
                from: 'Guest',
                time: '11:49 pm',
                text: 'Perfect, thank you. That’s everything we needed.',
            },
        ],
    },
    {
        title: 'AI voice calls on WhatsApp',
        soon: true,
        body: 'Guests call on WhatsApp and speak to the AI Concierge, which answers questions and guides them to book a room.',
        messages: [
            {
                from: 'Event',
                time: '2:05 pm',
                text: 'WhatsApp voice call',
            },
            {
                from: 'Guest',
                time: '2:05 pm',
                text: 'I’m calling to ask about a room for two this weekend.',
            },
            {
                from: 'Hotel',
                time: '2:05 pm',
                text: 'I can help with that. What dates would you like to stay?',
            },
            {
                from: 'Guest',
                time: '2:06 pm',
                text: 'Friday to Sunday, for two adults.',
            },
        ],
    },
    {
        title: 'Housekeeping',
        body: 'Guests request items in chat. Hotels track delivery and fulfillment in real time.',
        messages: [
            {
                from: 'Guest',
                time: '8:20 pm',
                text: 'Could we have two extra towels in room 204, please?',
            },
            {
                from: 'Hotel',
                time: '8:20 pm',
                text: 'Of course. I’ve sent your request to housekeeping. You can follow its status here.',
            },
            {
                from: 'Event',
                time: '8:34 pm',
                text: 'Housekeeping marked it delivered',
            },
            {
                from: 'Hotel',
                time: '8:34 pm',
                text: 'Your towels have been delivered. Anything else you need?',
            },
        ],
    },
    {
        title: 'Complaint resolution',
        body: 'Issues are logged, routed to the right team, and guests see the resolution status. The owner sees a report of all complaints.',
        messages: [
            {
                from: 'Guest',
                time: '9:14 pm',
                text: 'The air conditioning in room 204 isn’t cooling properly.',
            },
            {
                from: 'Hotel',
                time: '9:14 pm',
                text: 'I’m sorry about that. I’ve logged the issue and alerted our maintenance team.',
            },
            {
                from: 'Event',
                time: '9:41 pm',
                text: 'Maintenance marked it resolved',
            },
            {
                from: 'Hotel',
                time: '9:42 pm',
                text: 'Maintenance has marked the issue as resolved. Is the room comfortable now?',
            },
        ],
    },
    {
        title: 'Activities & offers',
        body: 'Push restaurant dining specials, special occasion packages, spa slots and other offers through the chat.',
        messages: [
            {
                from: 'Hotel',
                time: '4:30 pm',
                text: 'Planning a quiet evening? Our restaurant has a sunset dining special tonight. Would you like the details?',
            },
            {
                from: 'Guest',
                time: '4:41 pm',
                text: 'Yes, please! Is there an option for two?',
            },
            {
                from: 'Hotel',
                time: '4:41 pm',
                text: 'There is a dinner-for-two package. I can share the menu and help you request a table.',
            },
        ],
    },
];

type ConciergeFeature = (typeof features)[number];

/**
 * One scenario's thread. Every thread sits in the same grid cell and only the active one shows, so the chat window
 * keeps the height of its tallest thread and the section never jumps. Messages sit at the bottom, like a chat app.
 */
function ConciergeThread({
    feature,
    active,
}: {
    feature: ConciergeFeature;
    active: boolean;
}) {
    return (
        <div
            data-preview-content={active ? '' : undefined}
            aria-hidden={!active}
            inert={!active}
            className={`col-start-1 row-start-1 flex flex-col justify-end gap-4 ${active ? '' : 'invisible'}`}
        >
            <p className="self-center rounded-full border border-border px-3 py-1 text-xs text-foreground/75">
                {feature.soon
                    ? 'Coming soon · Illustrative voice call'
                    : 'Illustrative conversation'}
            </p>
            <ol
                className="flex flex-col gap-4"
                aria-label={
                    feature.soon
                        ? 'Sample voice-call transcript'
                        : 'Sample guest conversation'
                }
            >
                {feature.messages.map((message, index) =>
                    message.from === 'Event' ? (
                        <li
                            key={index}
                            className="inline-flex items-center gap-2 self-center rounded-full bg-chart-1/10 px-3 py-1.5 text-xs text-chart-1"
                        >
                            {feature.soon ? (
                                <Phone
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            ) : (
                                <Check
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            )}
                            {message.text} · {message.time}
                        </li>
                    ) : (
                        <li
                            key={index}
                            className={`max-w-[90%] sm:max-w-[82%] ${message.from === 'Guest' ? 'self-end text-right' : 'self-start'}`}
                        >
                            <p className="sr-only">
                                {message.from === 'Guest'
                                    ? 'Guest:'
                                    : 'AI Concierge:'}
                            </p>
                            <p
                                className={`rounded-2xl px-4 py-3 text-left text-sm leading-relaxed sm:px-5 ${message.from === 'Guest' ? 'rounded-tr-sm bg-muted text-foreground' : 'rounded-tl-sm bg-foreground text-background'}`}
                            >
                                {message.text}
                            </p>
                            <p className="mt-1.5 text-xs text-foreground/75">
                                {message.time}
                            </p>
                        </li>
                    ),
                )}
            </ol>
        </div>
    );
}

export function Concierge() {
    const copyRef = useScrollReveal();
    const chatRef = useScrollReveal(120);
    const {
        sectionRef,
        selected,
        paused,
        reducedMotion,
        manual,
        setFocused,
        select,
        togglePaused,
    } = usePreviewPlayback(features.length);
    const active = features[selected];

    return (
        <section
            ref={sectionRef}
            onPointerDownCapture={() => setFocused(false)}
            onKeyDownCapture={() => setFocused(true)}
            onFocusCapture={(event) =>
                setFocused(event.target.matches(':focus-visible'))
            }
            onBlurCapture={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget))
                    setFocused(false);
            }}
            id="concierge"
            aria-labelledby="concierge-heading"
            className="dark scroll-mt-24 bg-card py-16 text-foreground sm:py-20 lg:py-28"
        >
            <Container>
                <div ref={copyRef}>
                    <p className="text-xs font-medium tracking-widest text-chart-1 uppercase">
                        AI Concierge
                    </p>
                    <h2
                        id="concierge-heading"
                        className="mt-5 text-4xl leading-none font-medium tracking-tighter sm:text-5xl xl:text-6xl"
                    >
                        Less busywork.
                        <br />
                        <span className="text-chart-1">More welcome.</span>
                    </h2>
                </div>

                <div
                    ref={chatRef}
                    className="mt-10 grid gap-8 border-t border-border pt-8 sm:mt-16 sm:gap-12 sm:pt-10 lg:grid-cols-[1.1fr_0.9fr] lg:gap-20"
                >
                    <div
                        id="concierge-preview"
                        role="region"
                        aria-label="Concierge scenario preview"
                        aria-live={manual ? 'polite' : 'off'}
                        aria-atomic="true"
                        className="flex min-w-0 flex-col"
                    >
                        <div className="flex flex-1 flex-col overflow-hidden rounded-3xl border border-border bg-background/50">
                            <div className="flex items-center gap-3 border-b border-border px-5 py-4">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-chart-1/10 text-chart-1">
                                    <MessageCircle
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div className="min-w-0">
                                    <h3 className="text-sm font-medium">
                                        Hotel Borneo Bay
                                    </h3>
                                    <p className="mt-1 flex items-center gap-1.5 text-xs text-foreground/75">
                                        <span
                                            className="size-1.5 rounded-full bg-chart-1"
                                            aria-hidden="true"
                                        />
                                        AI Concierge · replies instantly
                                    </p>
                                </div>
                            </div>
                            <div className="grid flex-1 px-5 py-6 lg:py-5">
                                {features.map((feature, index) => (
                                    <ConciergeThread
                                        key={feature.title}
                                        feature={feature}
                                        active={selected === index}
                                    />
                                ))}
                            </div>
                            <div
                                aria-hidden="true"
                                className="mx-4 mb-4 flex items-center gap-3 rounded-full bg-muted py-2 pr-2 pl-5 text-sm text-foreground/75"
                            >
                                Message Hotel Borneo Bay…
                                <span className="ml-auto flex size-8 items-center justify-center rounded-full bg-chart-1 text-background">
                                    <ArrowUp className="size-4" />
                                </span>
                            </div>
                        </div>
                    </div>
                    <div>
                        <p className="mb-4 text-xs font-medium tracking-widest text-foreground/75 uppercase">
                            A little help, all stay long
                        </p>
                        <LandingAccordion
                            className="border-t border-border"
                            value={active.title}
                            onValueChange={(title) =>
                                select(
                                    features.findIndex(
                                        (feature) => feature.title === title,
                                    ),
                                )
                            }
                            items={features.map((feature) => ({
                                title: feature.title,
                                badge: feature.soon ? (
                                    <span className="rounded-full border border-border px-2 py-1 text-xs font-normal tracking-wider text-foreground/75 uppercase">
                                        Coming soon
                                    </span>
                                ) : undefined,
                                body: (
                                    <p className="pr-7 pb-6 text-sm leading-relaxed text-foreground/75">
                                        {feature.body}
                                    </p>
                                ),
                            }))}
                        />
                        {!reducedMotion && (
                            <button
                                type="button"
                                onClick={togglePaused}
                                className="mt-5 inline-flex min-h-11 items-center gap-2 text-xs font-medium text-foreground/75 hover:text-chart-1"
                                aria-label={
                                    paused
                                        ? 'Play concierge preview'
                                        : 'Pause concierge preview'
                                }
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
                                {paused ? 'Play preview' : 'Pause autoplay'}
                            </button>
                        )}
                    </div>
                </div>
            </Container>
        </section>
    );
}
