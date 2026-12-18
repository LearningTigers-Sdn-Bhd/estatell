import { Headset, GraduationCap, ArrowRight, Check } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Container } from './ui';
import { useScrollReveal, useStaggerReveal } from './use-reveal';

type PlanPreview = 'rooms' | 'channels' | 'website';

const plans: {
    tag: string;
    name: string;
    desc: string;
    points: string[];
    preview: PlanPreview;
}[] = [
    {
        tag: 'By room count',
        name: 'PMS',
        desc: 'The operational core for your property.',
        points: [
            'Reservations, front desk, housekeeping',
            'Dashboard and e-invoicing',
        ],
        preview: 'rooms',
    },
    {
        tag: 'By room count',
        name: 'Channel Manager',
        desc: 'One update reaches every channel.',
        points: [
            '9+ OTAs synced in real time',
            'Two-way availability sync',
            'Standalone or paired with PMS',
        ],
        preview: 'channels',
    },
    {
        tag: 'No OTA commission',
        name: 'Booking Engine',
        desc: 'Bookings made on your own website carry no OTA commission. A Booking Engine fee applies.',
        points: ['Your own website', 'FPX and card payments'],
        preview: 'website',
    },
];

/** Tonight's rooms in the PMS preview: 14 of 18 taken (`booked`, `arriving`), 4 free. */
const previewRooms = 'bbabxbabbxabbbxbab'.split('');

/** A small, decorative picture of what each plan does. Hidden from screen readers. */
function PlanPreviewArt({ kind }: { kind: PlanPreview }) {
    return (
        <div
            aria-hidden="true"
            className="grid content-center gap-2 rounded-xl bg-primary/7 p-3 text-xs font-medium sm:min-h-28 dark:bg-background/40"
        >
            {kind === 'rooms' && (
                <>
                    <span className="text-foreground/70">
                        Tonight · 14 / 18 rooms
                    </span>
                    <div className="grid grid-cols-9 gap-1 sm:grid-cols-6">
                        {previewRooms.map((room, index) => (
                            <span
                                key={index}
                                className={`h-4 rounded-sm sm:aspect-square sm:h-auto ${room === 'b' ? 'bg-primary dark:bg-chart-1' : room === 'a' ? 'bg-primary/30 dark:bg-chart-1/30' : 'bg-background dark:bg-card'}`}
                            />
                        ))}
                    </div>
                </>
            )}
            {kind === 'channels' &&
                ['Booking.com', 'Agoda', 'Trip.com'].map((ota) => (
                    <div key={ota} className="flex items-center gap-1.5">
                        <span className="rounded-full bg-background px-2 py-0.5 dark:bg-card">
                            {ota}
                        </span>
                        <span className="h-1.5 flex-1 rounded-full bg-primary/30 dark:bg-chart-1/30" />
                        <Check
                            className="size-3.5 shrink-0 text-primary dark:text-chart-1"
                            strokeWidth={2}
                        />
                    </div>
                ))}
            {kind === 'website' && (
                <div className="overflow-hidden rounded-lg bg-background dark:bg-card">
                    <div className="flex gap-1 border-b border-border px-2 py-1.5">
                        {[0, 1, 2].map((dot) => (
                            <span
                                key={dot}
                                className="size-1.5 rounded-full bg-border"
                            />
                        ))}
                    </div>
                    <div className="grid gap-1.5 p-2">
                        <div className="flex gap-1">
                            <span className="h-4 flex-1 rounded bg-muted dark:bg-background" />
                            <span className="h-4 flex-1 rounded bg-muted dark:bg-background" />
                        </div>
                        <span className="rounded-full bg-primary py-0.5 text-center text-primary-foreground dark:bg-chart-1 dark:text-background">
                            Book now
                        </span>
                    </div>
                </div>
            )}
        </div>
    );
}

const steps = [
    {
        label: 'Step 1',
        title: 'Book a walkthrough',
        body: 'A 20-minute call to map your rooms, rates and channels onto Estatell.',
    },
    {
        label: 'Step 2',
        title: 'Onboard in hours',
        body: 'We configure your PMS, Channel Manager and Booking Engine, then layer on AI Concierge, smart lock and e-invoicing automations.',
    },
    {
        label: 'Step 3',
        title: 'Your system goes live',
        body: 'Ready to take bookings and manage your property and guests.',
    },
    {
        label: 'Step 4',
        optional: true,
        title: 'Go live on WhatsApp',
        body: 'Guests can book and chat on the app they already use.',
    },
];

export function PlansSteps() {
    const plansHeadRef = useScrollReveal();
    const plansGridRef = useStaggerReveal(0.1);
    const plansCtaRef = useScrollReveal();
    const stepsHeadRef = useScrollReveal();
    const stepsGridRef = useStaggerReveal(0.08);
    const supportRef = useStaggerReveal(0.08);

    return (
        <>
            {/* Plans */}
            <section
                id="plans"
                aria-labelledby="plans-heading"
                className="scroll-mt-24 bg-primary/7 py-20 sm:py-24 lg:py-32 dark:bg-footer"
            >
                <Container>
                    <div className="grid gap-8 lg:grid-cols-[0.85fr_1.15fr] lg:grid-rows-[auto_1fr] lg:gap-x-16 lg:gap-y-8">
                        <div ref={plansHeadRef} className="lg:col-start-1">
                            <p className="text-xs font-medium tracking-widest text-primary uppercase dark:text-chart-1">
                                Pricing
                            </p>
                            <h2
                                id="plans-heading"
                                className="mt-5 text-4xl leading-none font-medium tracking-tighter sm:text-5xl xl:text-6xl"
                            >
                                Your property.
                                <br />
                                <span className="text-primary dark:text-chart-1">
                                    Your scale.
                                </span>
                            </h2>
                            <p className="mt-6 max-w-md text-base leading-relaxed text-foreground/70">
                                PMS and Channel Manager are priced by room-count
                                tier. You pay for the size of your property, not
                                a one-size-fits-all package.
                            </p>
                        </div>

                        <div
                            ref={plansGridRef}
                            className="lg:col-start-2 lg:row-span-2 lg:row-start-1"
                        >
                            <ul className="grid gap-2">
                                {plans.map((plan) => (
                                    <li
                                        key={plan.name}
                                        data-stagger
                                        className="grid gap-4 rounded-2xl bg-background p-5 sm:grid-cols-[1fr_11rem] sm:items-center sm:gap-5 sm:p-6 dark:bg-foreground/5"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                                <h3 className="text-xl font-medium tracking-tight sm:text-2xl">
                                                    {plan.name}
                                                </h3>
                                                <span className="rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary dark:bg-chart-1/15 dark:text-chart-1">
                                                    {plan.tag}
                                                </span>
                                            </div>
                                            <p className="mt-1.5 text-sm leading-relaxed text-foreground/70">
                                                {plan.desc}
                                            </p>
                                            <ul className="mt-3 flex flex-wrap gap-1.5">
                                                {plan.points.map((point) => (
                                                    <li
                                                        key={point}
                                                        className="inline-flex items-center gap-1.5 rounded-full bg-primary/7 py-1 pr-3 pl-2 text-xs dark:bg-background/40"
                                                    >
                                                        <Check
                                                            className="size-3.5 shrink-0 text-primary dark:text-chart-1"
                                                            strokeWidth={2}
                                                            aria-hidden="true"
                                                        />
                                                        {point}
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                        <div className="-order-1 sm:order-none">
                                            <PlanPreviewArt
                                                kind={plan.preview}
                                            />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </div>

                        <div
                            ref={plansCtaRef}
                            className="grid content-start justify-items-start gap-4 lg:col-start-1 lg:row-start-2"
                        >
                            <p className="text-sm leading-relaxed text-foreground/70">
                                Tell us about your property. We’ll walk you
                                through the pricing.
                            </p>
                            <a
                                href="https://wa.me/601162023988?text=Hi%2C%20I'd%20like%20room-count%20tier%20pricing%20for%20Estatell."
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-12 w-full shrink-0 items-center justify-center gap-4 rounded-full bg-primary px-5 py-3 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 motion-reduce:transition-none sm:w-auto sm:gap-5 sm:px-6 dark:bg-chart-1 dark:text-background dark:hover:bg-chart-1/90"
                            >
                                Get pricing on WhatsApp
                                <span className="sr-only">
                                    {' '}
                                    (opens in a new tab)
                                </span>
                                <ArrowRight
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                            </a>
                        </div>
                    </div>
                </Container>
            </section>

            {/* Get started */}
            <section
                id="start"
                aria-labelledby="start-heading"
                className="scroll-mt-24 py-16 sm:py-20 lg:py-28"
            >
                <Container>
                    <div className="grid gap-12 lg:grid-cols-[0.9fr_1.1fr] lg:gap-24">
                        <div ref={stepsHeadRef}>
                            <p className="text-xs font-medium tracking-widest text-primary uppercase dark:text-chart-1">
                                Get started
                            </p>
                            <h2
                                id="start-heading"
                                className="mt-5 text-4xl leading-none font-medium tracking-tighter sm:text-5xl xl:text-6xl"
                            >
                                Your next chapter.
                                <br />
                                <span className="text-primary dark:text-chart-1">
                                    Up and running.
                                </span>
                            </h2>
                            <p className="mt-6 max-w-sm text-base leading-relaxed text-foreground/70">
                                From the first walkthrough to your first
                                booking. We help you get set up, then stay by
                                your side.
                            </p>
                        </div>

                        <div ref={stepsGridRef}>
                            <ol>
                                {steps.map((step, index) => (
                                    <li
                                        key={step.label}
                                        className="relative pb-8 pl-16 before:absolute before:top-12 before:bottom-2 before:left-[23px] before:w-px before:bg-border last:pb-0 last:before:hidden sm:pl-20"
                                    >
                                        <div data-stagger className="relative">
                                            <span
                                                className={`absolute top-0 -left-16 flex size-12 items-center justify-center rounded-full text-sm font-medium tabular-nums sm:-left-20 ${index === 0 ? 'bg-primary text-primary-foreground dark:bg-chart-1 dark:text-background' : 'border border-border bg-background text-foreground/70'}`}
                                                aria-hidden="true"
                                            >
                                                0{index + 1}
                                            </span>
                                            <p className="flex items-center gap-2 text-xs font-medium text-primary dark:text-chart-1">
                                                {step.label}
                                                {step.optional && (
                                                    <Badge variant="outline">
                                                        Optional
                                                    </Badge>
                                                )}
                                            </p>
                                            <h3 className="mt-2 text-xl font-medium tracking-tight sm:text-2xl">
                                                {step.title}
                                            </h3>
                                            <p className="mt-2 max-w-md text-sm leading-relaxed text-foreground/70">
                                                {step.body}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </div>
                </Container>

                <div
                    className="mt-14 border-t border-dashed border-border lg:mt-20"
                    aria-hidden="true"
                />

                <Container>
                    <div
                        ref={supportRef}
                        className="grid gap-6 pt-8 sm:grid-cols-2 lg:grid-cols-3 lg:items-center lg:gap-10"
                    >
                        {[
                            {
                                icon: Headset,
                                title: 'Dedicated customer support',
                                body: 'Real people in your timezone.',
                            },
                            {
                                icon: GraduationCap,
                                title: 'Full onboarding & training',
                                body: 'A setup guide for every property.',
                            },
                        ].map((support) => (
                            <div
                                key={support.title}
                                data-stagger
                                className="flex items-start gap-4"
                            >
                                <support.icon
                                    className="mt-1 size-6 shrink-0 text-primary dark:text-chart-1"
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                                <div>
                                    <h3 className="text-base font-medium tracking-tight">
                                        {support.title}
                                    </h3>
                                    <p className="mt-1 text-sm text-foreground/70">
                                        {support.body}
                                    </p>
                                </div>
                            </div>
                        ))}
                        <div
                            data-stagger
                            className="sm:col-span-2 lg:col-span-1 lg:justify-self-end"
                        >
                            <a
                                href="#contact"
                                className="inline-flex min-h-12 w-full items-center justify-center gap-4 rounded-full bg-primary px-5 py-3 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 motion-reduce:transition-none sm:w-auto sm:gap-5 sm:px-6 dark:bg-chart-1 dark:text-background dark:hover:bg-chart-1/90"
                            >
                                Book a walkthrough
                                <ArrowRight
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                            </a>
                        </div>
                    </div>
                </Container>
            </section>
        </>
    );
}
