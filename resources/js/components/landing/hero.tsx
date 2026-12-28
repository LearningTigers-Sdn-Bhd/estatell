import {
    ArrowRight,
    BedDouble,
    CalendarCheck,
    KeyRound,
    MessageCircle,
} from 'lucide-react';
import { whatsappUrl } from './closing';
import { WelcomeScreen } from './welcome-screen';

/** Only facts the product backs up: update these when they change. */
const proofs = [
    {
        value: 'Live in hours',
        label: 'We configure your rooms, rates and channels',
    },
    { value: '9+ OTAs', label: 'Two-way sync of rates and rooms' },
    { value: 'LHDN e-invoice', label: 'Sent to MyInvois from the PMS' },
];

/** Only integrations that work today. */
const partners = [
    { name: 'TTLock', logo: 'ttlock' },
    { name: 'eLock', logo: 'elock' },
    { name: 'Bukku Accounting', logo: 'bukku' },
    { name: 'QNE Accounting', logo: 'qne' },
    { name: 'LHDN MyInvois', logo: 'lhdn' },
];

const statuses = [
    { label: 'Booking confirmed', icon: CalendarCheck },
    { label: 'Room ready', icon: BedDouble },
    { label: 'Guest checked in', icon: KeyRound },
];

export function Hero() {
    return (
        <>
            <WelcomeScreen />
            <section
                aria-labelledby="hero-heading"
                className="dark relative isolate flex min-h-dvh flex-col overflow-hidden bg-background text-foreground"
            >
                <img
                    src="/images/landing/boutique-hotel-lobby.webp"
                    srcSet="/images/landing/boutique-hotel-lobby-sm.webp 836w, /images/landing/boutique-hotel-lobby.webp 1672w"
                    sizes="100vw"
                    alt=""
                    className="absolute inset-0 size-full object-cover object-[60%_center] opacity-15"
                />

                <div className="relative mx-auto flex w-full max-w-7xl flex-1 flex-col justify-center px-5 pt-28 pb-18 sm:px-8 lg:pt-32">
                    <div className="grid items-center gap-10 lg:grid-cols-2 lg:gap-6 xl:grid-cols-12 xl:gap-8">
                        <div className="max-w-xl min-w-0 xl:col-span-5">
                            <p className="text-xs font-medium tracking-widest text-chart-1 uppercase">
                                The hotel operating core
                            </p>
                            <h1
                                id="hero-heading"
                                className="mt-4 flex flex-col gap-1 text-3xl leading-none font-medium tracking-tighter text-foreground sm:text-[clamp(2.5rem,4vw,3.25rem)]"
                            >
                                <span>Hotel PMS, </span>
                                <span>channel manager </span>
                                <span>and booking engine </span>
                                <span className="text-chart-1">
                                    in one system
                                </span>
                            </h1>
                            <p className="mt-5 max-w-lg text-base leading-relaxed text-foreground/85">
                                Run your hotel from one system, not five: PMS,
                                channel manager, booking engine, check-in and
                                messaging. AI is built in, for budget hotels,
                                boutique stays and resorts.
                            </p>
                            <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                                <a
                                    href="#contact"
                                    className="inline-flex min-h-12 items-center justify-center gap-3 rounded-full bg-chart-1 px-5 py-3 text-sm font-medium text-background transition-colors hover:bg-foreground motion-reduce:transition-none"
                                >
                                    Book a 20-minute walkthrough
                                    <ArrowRight
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                </a>
                                <a
                                    href={whatsappUrl}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-12 items-center justify-center gap-2 rounded-full border border-foreground/40 px-5 py-3 text-sm font-medium text-foreground transition-colors hover:bg-foreground/10 motion-reduce:transition-none"
                                >
                                    <MessageCircle
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    WhatsApp us
                                </a>
                            </div>
                            <p className="mt-3 text-sm text-foreground/75">
                                Set up in hours, with training included.
                            </p>
                        </div>
                        <figure
                            data-welcome-rise
                            className="mx-auto w-full max-w-3xl min-w-0 overflow-hidden rounded-xl bg-footer shadow-xl ring-1 ring-foreground/15 xl:col-span-7"
                        >
                            <img
                                src="/images/landing/room-calendar.webp"
                                srcSet="/images/landing/room-calendar-sm.webp 800w, /images/landing/room-calendar.webp 1440w"
                                sizes="(min-width: 1280px) 42rem, (min-width: 1024px) 46vw, (min-width: 832px) 47rem, 100vw"
                                alt="Estatell room calendar showing bookings, room status and occupancy for each night"
                                width={1440}
                                height={900}
                                className="h-auto w-full"
                            />
                            <figcaption>
                                <ol className="grid grid-cols-3 divide-x divide-foreground/15 py-4 text-xs font-medium text-foreground/90 xl:text-sm">
                                    {statuses.map(({ label, icon: Icon }) => (
                                        <li
                                            key={label}
                                            className="flex flex-col items-center justify-center gap-2 px-1 text-center text-balance sm:flex-row"
                                        >
                                            <Icon
                                                aria-hidden="true"
                                                className="size-4 shrink-0 text-chart-1"
                                            />
                                            {label}
                                        </li>
                                    ))}
                                </ol>
                            </figcaption>
                        </figure>
                    </div>

                    <dl className="mt-12 grid gap-5 border-y border-foreground/15 py-6 sm:grid-cols-3 sm:gap-8 lg:mt-14">
                        {proofs.map((proof) => (
                            <div key={proof.value}>
                                <dt className="text-2xl font-medium tracking-tight text-foreground">
                                    {proof.value}
                                </dt>
                                <dd className="mt-1 text-sm text-foreground/85">
                                    {proof.label}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <div className="mt-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:gap-12">
                        <p
                            id="hero-partners"
                            className="shrink-0 text-sm text-foreground/75"
                        >
                            Works with
                        </p>
                        <ul
                            aria-labelledby="hero-partners"
                            className="grid flex-1 grid-cols-2 gap-x-3 gap-y-4 text-xs font-medium text-foreground/85 sm:text-sm md:flex md:items-center md:justify-between"
                        >
                            {partners.map(({ name, logo }) => (
                                <li
                                    key={logo}
                                    className="flex items-center gap-2"
                                >
                                    <img
                                        src={`/images/landing/partners/${logo}.webp`}
                                        alt=""
                                        width={20}
                                        height={20}
                                        className="size-5 shrink-0 object-contain opacity-85 mix-blend-screen"
                                    />
                                    {name}
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </section>
        </>
    );
}
