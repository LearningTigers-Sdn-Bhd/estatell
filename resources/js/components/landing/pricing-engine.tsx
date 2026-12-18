import { useState } from 'react';
import { Layers, Globe2, Radio } from 'lucide-react';
import { Container } from './ui';
import { useScrollReveal } from './use-reveal';

const tiers = [
    { band: '0 – 40%', rate: 200 },
    { band: '40 – 60%', rate: 225 },
    { band: '60 – 80%', rate: 250 },
    { band: '80 – 100%', rate: 300 },
];

const points = [
    {
        icon: Layers,
        title: 'Pre-set tiers',
        body: 'Define the rate for each occupancy band once.',
    },
    {
        icon: Globe2,
        title: 'Price by guest market',
        body: 'Set rates by where guests come from, such as Europe or Asia, and hold your rate for the markets you want to attract.',
    },
    {
        icon: Radio,
        title: 'Pushed to every channel',
        body: 'The Channel Manager sends new rates to OTAs and your direct channel.',
    },
];

export function PricingEngine() {
    const [occupancy, setOccupancy] = useState(65);
    const activeIndex =
        occupancy < 40 ? 0 : occupancy < 60 ? 1 : occupancy < 80 ? 2 : 3;
    const activeRate = tiers[activeIndex].rate;

    const demoRef = useScrollReveal();
    const copyRef = useScrollReveal(120);

    return (
        <section
            id="pricing-engine"
            aria-labelledby="pricing-engine-heading"
            className="scroll-mt-24 py-16 sm:py-24"
        >
            <Container>
                <div ref={copyRef} className="max-w-3xl">
                    <p className="text-xs font-medium tracking-widest text-primary uppercase dark:text-chart-1">
                        Dynamic pricing
                    </p>
                    <h2
                        id="pricing-engine-heading"
                        className="mt-5 text-4xl leading-none font-medium tracking-tighter sm:text-5xl xl:text-6xl"
                    >
                        Demand changes.
                        <br />
                        <span className="text-primary dark:text-chart-1">
                            Your rates keep up.
                        </span>
                    </h2>
                    <p className="mt-6 max-w-2xl text-base leading-relaxed text-foreground/70">
                        Set occupancy-based rate tiers once. The engine adjusts
                        pricing automatically as occupancy changes, then pushes
                        the new rate to every connected channel.
                    </p>
                </div>

                <div
                    ref={demoRef}
                    className="mt-12 grid items-center gap-10 sm:mt-16 lg:grid-cols-[1.1fr_0.9fr] lg:gap-20"
                >
                    <div>
                        <p className="text-xs font-medium tracking-widest text-foreground/70 uppercase">
                            Try the pricing engine
                        </p>
                        <output
                            htmlFor="occupancy"
                            className="mt-5 flex flex-wrap items-baseline gap-x-4 gap-y-2"
                            aria-live="off"
                        >
                            <span className="text-5xl leading-none font-medium tracking-tighter text-primary tabular-nums sm:text-7xl dark:text-chart-1">
                                RM {activeRate}
                            </span>
                            <span className="text-sm text-foreground/70">
                                Current room rate
                            </span>
                        </output>
                        <div className="mt-8">
                            <label
                                htmlFor="occupancy"
                                className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2 text-sm"
                            >
                                <span className="font-medium">
                                    Current occupancy
                                </span>
                                <span className="shrink-0 text-xl font-medium tabular-nums">
                                    {occupancy}%
                                </span>
                            </label>
                            <input
                                id="occupancy"
                                type="range"
                                min={0}
                                max={100}
                                step={5}
                                value={occupancy}
                                onChange={(e) =>
                                    setOccupancy(Number(e.target.value))
                                }
                                aria-valuetext={`${occupancy}% occupancy, room rate RM ${activeRate}`}
                                className="mt-2 h-11 w-full cursor-pointer accent-primary"
                            />
                            <div
                                className="flex justify-between text-xs text-foreground/70"
                                aria-hidden="true"
                            >
                                <span>0% occupancy</span>
                                <span>100%</span>
                            </div>
                        </div>
                        <p className="mt-5 text-xs leading-relaxed text-foreground/70">
                            Illustrative rates. Move the slider to see the
                            active tier change.
                        </p>
                    </div>

                    <div className="overflow-hidden rounded-2xl border border-foreground/10 bg-background shadow-2xl">
                        <div
                            className="flex h-11 items-center gap-2 border-b border-border bg-muted px-3.5"
                            aria-hidden="true"
                        >
                            <span className="size-3 rounded-full bg-destructive" />
                            <span className="size-3 rounded-full bg-warning" />
                            <span className="size-3 rounded-full bg-success" />
                        </div>
                        <table className="w-full table-fixed border-collapse text-left text-sm">
                            <caption className="sr-only">
                                Example occupancy-based rate tiers
                            </caption>
                            <thead>
                                <tr className="border-b border-border bg-muted/50 text-xs font-medium tracking-wider text-foreground/55 uppercase">
                                    <th
                                        scope="col"
                                        className="w-11 border-r border-border px-2 py-2.5 text-right font-mono font-normal max-sm:hidden"
                                    >
                                        #
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-4 py-2.5 font-medium"
                                    >
                                        Occupancy band
                                    </th>
                                    <th
                                        scope="col"
                                        className="w-32 px-4 py-2.5 text-right font-mono font-medium"
                                    >
                                        Rate (RM)
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {tiers.map((tier, index) => (
                                    <tr
                                        key={tier.band}
                                        aria-current={
                                            index === activeIndex
                                                ? 'true'
                                                : undefined
                                        }
                                        className={`border-b border-border transition-colors last:border-b-0 motion-reduce:transition-none ${index === activeIndex ? 'bg-primary/6 text-primary dark:bg-chart-1/8 dark:text-chart-1' : 'text-foreground/70'}`}
                                    >
                                        <td
                                            className="border-r border-border px-2 py-3.5 text-right font-mono text-xs text-foreground/40 max-sm:hidden"
                                            aria-hidden="true"
                                        >
                                            {index + 1}
                                        </td>
                                        <th
                                            scope="row"
                                            className="px-4 py-3.5 font-normal"
                                        >
                                            <span className="inline-flex flex-wrap items-center gap-2">
                                                {tier.band}
                                                {index === activeIndex && (
                                                    <span className="text-xs font-medium tracking-wide uppercase">
                                                        Active
                                                    </span>
                                                )}
                                            </span>
                                        </th>
                                        <td className="px-4 py-3.5 text-right font-mono whitespace-nowrap tabular-nums">
                                            {tier.rate.toFixed(2)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </Container>

            <div
                className="mt-16 border-t border-dashed border-border sm:mt-20"
                aria-hidden="true"
            />

            <Container>
                <div className="grid gap-8 pt-12 sm:grid-cols-3 sm:gap-6 sm:pt-16 lg:gap-12">
                    {points.map((point) => (
                        <div key={point.title}>
                            <point.icon
                                className="size-5 text-primary dark:text-chart-1"
                                strokeWidth={1.5}
                                aria-hidden="true"
                            />
                            <h3 className="mt-4 text-base font-medium tracking-tight">
                                {point.title}
                            </h3>
                            <p className="mt-2 text-sm leading-relaxed text-foreground/70">
                                {point.body}
                            </p>
                        </div>
                    ))}
                </div>
            </Container>
        </section>
    );
}
