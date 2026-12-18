import { Info, KeyRound, QrCode, RefreshCw, ScanLine } from 'lucide-react';
import { Container } from './ui';
import { useScrollReveal, useStaggerReveal } from './use-reveal';

const steps = [
    {
        icon: QrCode,
        title: 'Scan your booking',
        body: 'Guests who pre-checked in scan the QR from their email or WhatsApp.',
    },
    {
        icon: ScanLine,
        title: 'Verify your ID',
        body: 'Scan a passport or ID and capture the guest’s signature.',
    },
    {
        icon: KeyRound,
        title: 'Collect the key',
        body: 'A room key or smart-lock PIN, with a printed receipt.',
    },
];

export function Kiosk() {
    const copyRef = useScrollReveal();
    const artRef = useScrollReveal(120);
    const stepsRef = useStaggerReveal(0.08);

    return (
        <section
            id="kiosk"
            aria-labelledby="kiosk-heading"
            className="scroll-mt-24 py-16 sm:py-20 lg:py-28"
        >
            <Container className="grid gap-x-16 gap-y-10 lg:grid-cols-2">
                <div ref={copyRef}>
                    <p className="text-xs font-medium tracking-widest text-primary uppercase dark:text-chart-1">
                        Self check-in kiosk
                    </p>
                    <h2
                        id="kiosk-heading"
                        className="mt-5 text-4xl leading-none font-medium tracking-tighter sm:text-5xl xl:text-6xl"
                    >
                        Arrive. Scan.
                        <br />
                        <span className="text-primary dark:text-chart-1">
                            Settle in.
                        </span>
                    </h2>
                    <p className="mt-6 max-w-md text-base leading-relaxed text-foreground/70">
                        A warm welcome, even when the front desk is busy. Let
                        guests check in, verify their details and collect a key
                        at their own pace.
                    </p>
                </div>
                <figure
                    ref={artRef}
                    className="relative aspect-4/5 overflow-hidden rounded-3xl bg-muted lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:aspect-auto"
                >
                    <img
                        src="/images/landing/self-checkin-kiosk-v2.webp"
                        alt="Freestanding black and silver Estatell kiosk with a hotel welcome screen offering booking QR scanning, ID verification and key collection, in a warm stone lobby."
                        width={1200}
                        height={1200}
                        loading="lazy"
                        className="absolute inset-0 size-full object-cover object-[center_55%]"
                    />
                    <figcaption className="absolute inset-x-4 bottom-4 flex">
                        <span className="flex w-fit items-start gap-2 rounded-2xl bg-background/80 px-3 py-2 text-xs leading-snug text-foreground backdrop-blur-md sm:items-center sm:rounded-full">
                            <Info
                                className="size-4 shrink-0"
                                strokeWidth={1.5}
                                aria-hidden="true"
                            />
                            <span className="grid text-balance sm:block">
                                <span>Illustrative hardware and screen.</span>{' '}
                                <span>Options vary by property.</span>
                            </span>
                        </span>
                    </figcaption>
                </figure>
                <div ref={stepsRef}>
                    <ol className="grid">
                        {steps.map((step, index) => (
                            <li
                                key={step.title}
                                data-stagger
                                className="relative flex gap-4 pb-6"
                            >
                                <span
                                    className={`absolute top-11 bottom-1 left-4.5 w-px ${index === steps.length - 1 ? 'border-l border-dashed border-primary/55 dark:border-chart-1/55' : 'bg-border'}`}
                                    aria-hidden="true"
                                />
                                <span className="flex size-9 shrink-0 items-center justify-center rounded-full border border-border bg-background text-sm font-medium text-primary tabular-nums dark:text-chart-1">
                                    {index + 1}
                                </span>
                                <div className="pt-1.5">
                                    <div className="flex items-center gap-2.5">
                                        <h3 className="text-lg font-medium tracking-tight">
                                            {step.title}
                                        </h3>
                                        <step.icon
                                            className="size-4 shrink-0 text-primary dark:text-chart-1"
                                            strokeWidth={1.5}
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <p className="mt-1 max-w-sm text-sm leading-relaxed text-foreground/70">
                                        {step.body}
                                    </p>
                                </div>
                            </li>
                        ))}
                        <li data-stagger className="flex gap-4">
                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full border border-dashed border-primary bg-background text-primary dark:border-chart-1 dark:text-chart-1">
                                <RefreshCw
                                    className="size-4"
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="pt-1.5">
                                <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                    <h3 className="text-lg font-medium tracking-tight text-primary dark:text-chart-1">
                                        Connected to your PMS
                                    </h3>
                                    <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary dark:bg-chart-1/15 dark:text-chart-1">
                                        Automatic
                                    </span>
                                </div>
                                <p className="mt-1 max-w-sm text-sm leading-relaxed text-foreground/70">
                                    Guest records and room status stay in sync,
                                    so your team sees every arrival.
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>
            </Container>
        </section>
    );
}
