import { useState } from 'react';
import { Container } from './ui';
import { useScrollReveal } from './use-reveal';

export function SavingsCalculator() {
    const copyRef = useScrollReveal();

    return (
        <section
            id="save-ota"
            aria-labelledby="savings-heading"
            className="dark scroll-mt-24 bg-background py-10 text-foreground sm:py-14"
        >
            <Container>
                <div ref={copyRef} className="max-w-3xl">
                    <p className="text-xs font-medium tracking-widest text-chart-1 uppercase">
                        Direct booking platform
                    </p>
                    <h2
                        id="savings-heading"
                        className="mt-5 text-4xl leading-none font-medium tracking-tighter sm:text-5xl xl:text-6xl"
                    >
                        More direct.
                        <br />
                        <span className="text-chart-1">
                            More stays with you.
                        </span>
                    </h2>
                    <p className="mt-6 max-w-2xl text-base leading-relaxed text-foreground/75">
                        Bring more direct bookings to your hotel through
                        WhatsApp, connected to Estatell. Keep more of every
                        stay.
                    </p>
                </div>

                <div className="mt-10 grid items-center gap-10 sm:mt-14 lg:grid-cols-[0.85fr_1.15fr] lg:gap-16">
                    <div className="order-2 grid gap-8 lg:order-1">
                        <div>
                            <span className="text-xs font-medium tracking-widest text-chart-1 uppercase">
                                More ways to find you
                            </span>
                            <h3 className="mt-3 text-2xl font-medium tracking-tight">
                                More direct bookings.
                                <br />A conversation that converts.
                            </h3>
                            <p className="mt-4 max-w-md text-sm leading-relaxed text-foreground/75">
                                On WhatsApp, AI answers enquiries and guides
                                guests through booking, any time of day.
                            </p>
                        </div>
                        <div className="border-t border-border pt-6">
                            <p className="text-lg font-medium tracking-tight">
                                Small shifts. More value per stay.
                            </p>
                            <p className="mt-3 max-w-md text-sm leading-relaxed text-foreground/75">
                                Move a share of your OTA bookings to direct and
                                keep the commission you'd pay. Try your numbers
                                to see the monthly difference.
                            </p>
                        </div>
                        <dl className="border-t border-border pt-6">
                            <dt className="text-sm text-foreground/75">
                                OTA commission
                            </dt>
                            <dd className="mt-3 text-4xl font-medium tracking-tight">
                                18–25%
                            </dd>
                            <dd className="mt-2 text-xs leading-relaxed text-foreground/75">
                                Comparison range used in this estimate
                            </dd>
                        </dl>
                    </div>

                    <SavingsEstimate />
                </div>
            </Container>
        </section>
    );
}

/**
 * The calculator card: monthly OTA revenue and the share moved to direct give the OTA commission kept (18–25%), before direct channel fees.
 * The home page shows it in SavingsCalculator; the /for/* pages show it with their own starting revenue. `idPrefix` keeps
 * the slider ids unique when a page has its own copy.
 */
export function SavingsEstimate({
    defaultRevenue = 100_000,
    idPrefix = '',
}: {
    defaultRevenue?: number;
    idPrefix?: string;
}) {
    const [revenue, setRevenue] = useState(defaultRevenue);
    const [share, setShare] = useState(20);
    const calcRef = useScrollReveal(120);
    const revenueId = `${idPrefix}revenue`;
    const shareId = `${idPrefix}share`;

    const moved = revenue * (share / 100);
    const saveLow = moved * 0.18;
    const saveHigh = moved * 0.25;

    return (
        <div
            ref={calcRef}
            className="order-1 rounded-3xl border border-border bg-muted/50 p-6 sm:p-8 lg:order-2"
        >
            <p className="text-xs font-medium tracking-widest text-foreground/75 uppercase">
                Your savings potential
            </p>
            <output
                htmlFor={`${revenueId} ${shareId}`}
                className="mt-6 block"
                aria-live="off"
            >
                <span className="block text-sm text-foreground/75">
                    OTA commission you keep each month
                </span>
                <span className="mt-3 block text-[clamp(2rem,4.5vw,3.75rem)] leading-none font-medium tracking-tighter text-chart-1 tabular-nums">
                    RM {Math.round(saveLow).toLocaleString('en-MY')}
                </span>
                <span className="mt-3 block text-xl tracking-tight text-foreground/75 tabular-nums">
                    to RM {Math.round(saveHigh).toLocaleString('en-MY')}
                </span>
            </output>

            <div className="mt-9 border-t border-border pt-6">
                <label
                    htmlFor={revenueId}
                    className="flex flex-wrap items-baseline justify-between gap-2 text-sm"
                >
                    <span className="text-foreground/75">
                        Monthly OTA revenue
                    </span>
                    <span className="shrink-0 font-medium tabular-nums">
                        RM {revenue.toLocaleString('en-MY')}
                    </span>
                </label>
                <input
                    id={revenueId}
                    type="range"
                    min={10_000}
                    max={500_000}
                    step={10_000}
                    value={revenue}
                    onChange={(e) => setRevenue(Number(e.target.value))}
                    aria-valuetext={`RM ${revenue.toLocaleString('en-MY')}`}
                    className="mt-2 h-11 w-full cursor-pointer accent-primary [color-scheme:dark]"
                />
                <div
                    className="flex justify-between text-xs text-foreground/75"
                    aria-hidden="true"
                >
                    <span>RM 10,000</span>
                    <span>RM 500,000</span>
                </div>
            </div>
            <div className="mt-7">
                <label
                    htmlFor={shareId}
                    className="flex items-baseline justify-between gap-3 text-sm"
                >
                    <span className="text-foreground/75">Move to direct</span>
                    <span className="font-medium tabular-nums">{share}%</span>
                </label>
                <input
                    id={shareId}
                    type="range"
                    min={5}
                    max={50}
                    step={5}
                    value={share}
                    onChange={(e) => setShare(Number(e.target.value))}
                    aria-valuetext={`${share}% moved to direct`}
                    className="mt-2 h-11 w-full cursor-pointer accent-primary [color-scheme:dark]"
                />
                <div
                    className="flex justify-between text-xs text-foreground/75"
                    aria-hidden="true"
                >
                    <span>5%</span>
                    <span>50%</span>
                </div>
            </div>
            <p className="mt-7 border-t border-border pt-5 text-xs leading-relaxed text-foreground/75">
                Example based on moving {share}% of OTA revenue to direct
                bookings, compared with 18–25% OTA commission. Direct channel
                fees apply. Final pricing may differ.
            </p>
        </div>
    );
}
