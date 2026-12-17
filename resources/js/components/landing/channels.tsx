import { BookingJourney } from './booking-journey';
import { BrandGrid } from './brand-grid';
import { ChannelFlow } from './channel-flow';
import { Container } from './ui';
import { useScrollReveal } from './use-reveal';

const otas = [
    { name: 'Airbnb', src: '/images/landing/ota/airbnb.png' },
    { name: 'Agoda', src: '/images/landing/ota/agoda.png' },
    { name: 'Booking.com', src: '/images/landing/ota/bookingcom.png' },
    { name: 'Expedia', src: '/images/landing/ota/expedia.png' },
    { name: 'Klook', src: '/images/landing/ota/klook.png' },
    { name: 'Tiket.com', src: '/images/landing/ota/tiketcom.png' },
    { name: 'Traveloka', src: '/images/landing/ota/traveloka.png' },
    { name: 'Trip.com', src: '/images/landing/ota/tripcom.png' },
];

const benefits = [
    {
        title: 'No overbooking',
        body: 'A room sold on one channel closes on the others.',
    },
    {
        title: 'No manual errors',
        body: 'Stop copying rates between extranets and spreadsheets.',
    },
    {
        title: 'One login',
        body: 'Manage every channel from a single dashboard.',
    },
];

export function Channels() {
    const cmCopyRef = useScrollReveal();
    const cmDiagramRef = useScrollReveal(120);

    return (
        <>
            {/* Channel Manager */}
            <style>{`
.channels-track { animation: channels-marquee 36s linear infinite; }
.channels-strip { mask-image: linear-gradient(90deg, transparent, black 8%, black 92%, transparent); }
.channels-strip:hover .channels-track { animation-play-state: paused; }
.channels-numeral { color: transparent; -webkit-text-stroke: 1px color-mix(in oklch, var(--color-foreground) 22%, transparent); transition: color .3s, -webkit-text-stroke-color .3s; }
.channels-benefit:hover .channels-numeral { color: var(--color-primary); -webkit-text-stroke-color: var(--color-primary); }
.dark .channels-benefit:hover .channels-numeral { color: var(--chart-1); -webkit-text-stroke-color: var(--chart-1); }
@keyframes channels-marquee { to { transform: translateX(-50%); } }
@media (max-width: 639px) { .channels-track { animation-duration: 26s; } }
@media (prefers-reduced-motion: reduce) { .channels-track { animation: none; } .channels-strip { mask-image: none; } }
`}</style>
            <section
                id="channels"
                className="scroll-mt-24 border-y border-border bg-muted pt-10 pb-12 sm:pt-14 sm:pb-16 lg:pt-16 dark:bg-background"
            >
                <Container>
                    <div
                        ref={cmCopyRef}
                        className="grid gap-8 lg:grid-cols-[1.2fr_1fr] lg:items-end lg:gap-20"
                    >
                        <div>
                            <p className="text-xs font-medium tracking-widest text-foreground/70 uppercase">
                                Channel Manager
                            </p>
                            <h2 className="mt-5 text-4xl leading-none font-medium tracking-tighter sm:text-5xl lg:text-6xl">
                                One update.
                                <br />
                                Everywhere you sell.
                            </h2>
                        </div>
                        <div>
                            <p className="max-w-md text-base leading-relaxed text-foreground/70">
                                Your rates, rooms and availability — working
                                together across every connected OTA and your
                                direct channel. Update in Estatell. Two-way sync
                                takes care of the rest.
                            </p>
                        </div>
                    </div>

                    <div ref={cmDiagramRef} className="mt-12 sm:mt-16">
                        <figure aria-label="Update rates and inventory in Estatell, which synchronizes availability with your connected booking channels.">
                            <ChannelFlow />
                        </figure>
                    </div>
                </Container>

                <div className="channels-strip mt-12 overflow-hidden border-y border-border bg-background sm:mt-16">
                    <ul className="channels-track flex w-max bg-background motion-reduce:w-full motion-reduce:flex-wrap motion-reduce:justify-center">
                        {[...otas, ...otas].map((ota, i) => {
                            const isCopy = i >= otas.length;

                            return (
                                <li
                                    key={`${ota.name}-${i}`}
                                    aria-hidden={isCopy || undefined}
                                    className={`group/ota relative grid h-20 w-32 flex-none place-items-center border-r border-border transition-colors duration-300 hover:bg-muted sm:h-26 sm:w-50 ${isCopy ? 'motion-reduce:hidden' : ''}`}
                                >
                                    <img
                                        src={ota.src}
                                        alt={isCopy ? '' : ota.name}
                                        loading="lazy"
                                        className="max-h-7.5 w-auto max-w-24 rounded-md object-contain px-1.5 py-1 transition duration-300 group-hover/ota:-translate-y-1.5 motion-reduce:transition-none sm:max-h-9 sm:max-w-28 dark:mix-blend-screen dark:hue-rotate-180 dark:invert dark:saturate-130"
                                    />
                                    <span className="absolute bottom-1.5 flex translate-y-1 items-center gap-1.5 text-xs text-foreground/70 opacity-0 transition duration-300 group-hover/ota:translate-y-0 group-hover/ota:opacity-100 sm:bottom-3">
                                        <span className="size-1.5 rounded-full bg-primary ring-3 ring-primary/15" />
                                        Connected
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </div>
                <p className="mt-5 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 px-5 text-sm text-foreground/70">
                    <span>Plus your own channels</span>
                    <span aria-hidden="true">/</span>
                    <span className="text-foreground">
                        Direct booking & walk-ins
                    </span>
                </p>

                <Container>
                    <div className="mt-12 grid gap-3 sm:mt-16 lg:grid-cols-3">
                        <div className="dark relative overflow-hidden rounded-2xl bg-background p-6 text-foreground sm:flex sm:items-end sm:justify-between sm:gap-8 sm:p-8 lg:min-h-75 lg:flex-col lg:items-start">
                            <BrandGrid />
                            <h3 className="relative text-3xl leading-tight font-medium tracking-tight sm:flex-none sm:text-4xl">
                                Less admin.
                                <br />
                                <span className="text-chart-1">
                                    More control.
                                </span>
                            </h3>
                            <p className="relative mt-7 max-w-xs text-sm leading-relaxed text-foreground/75 sm:mt-0">
                                Start with Channel Manager on its own. Connect
                                Estatell PMS when you want your front desk in
                                sync, too.
                            </p>
                        </div>
                        <ul className="grid gap-3 sm:grid-cols-3 lg:col-span-2">
                            {benefits.map((benefit, i) => (
                                <li
                                    key={benefit.title}
                                    className="channels-benefit flex gap-4 rounded-2xl border border-border bg-background p-5 transition-transform duration-300 hover:-translate-y-1 sm:flex-col sm:gap-0 sm:p-6 lg:p-7 dark:bg-card"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="channels-numeral text-5xl leading-none font-medium tracking-tighter tabular-nums sm:mb-auto sm:pb-6 sm:text-6xl lg:pb-9 lg:text-7xl"
                                    >
                                        0{i + 1}
                                    </span>
                                    <div>
                                        <h4 className="text-lg font-medium tracking-tight">
                                            {benefit.title}
                                        </h4>
                                        <p className="mt-1.5 text-sm leading-relaxed text-foreground/70 lg:min-h-17">
                                            {benefit.body}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                </Container>
            </section>

            <BookingJourney />
        </>
    );
}
