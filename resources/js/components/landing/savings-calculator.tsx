import { Container } from './ui';
import { useScrollReveal } from './use-reveal';
import { savingsLimits, useSavingsEstimate } from './use-savings-estimate';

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
    const { revenue, setRevenue, share, setShare, saveLow, saveHigh } =
        useSavingsEstimate(defaultRevenue);
    const calcRef = useScrollReveal(120);
    const revenueId = `${idPrefix}revenue`;
    const shareId = `${idPrefix}share`;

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

const ledgerMoney = (amount: number) =>
    Math.round(amount).toLocaleString('en-MY', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

/**
 * The /for/* savings calculator drawn as an accounting app in a desktop window: numbered ledger lines, the sliders in
 * the Basis column and the kept commission as the double-underlined total. The window follows the light or dark mode.
 * Below `sm` each line stacks: the item and amount on top, the slider or basis under them.
 */
export function SavingsLedger({
    defaultRevenue = 100_000,
    idPrefix = '',
}: {
    defaultRevenue?: number;
    idPrefix?: string;
}) {
    const { revenue, setRevenue, share, setShare, moved, saveLow, saveHigh } =
        useSavingsEstimate(defaultRevenue);
    const windowRef = useScrollReveal(120);
    const revenueId = `${idPrefix}revenue`;
    const shareId = `${idPrefix}share`;
    const { revenue: revenueLimits, share: shareLimits } = savingsLimits;

    const row =
        'border-b border-border max-sm:grid max-sm:grid-cols-[1fr_auto] max-sm:gap-x-4';
    const numberCell =
        'border-r border-border px-2 py-3.5 text-right font-mono text-xs text-foreground/40 max-sm:hidden';
    const itemCell = 'px-4 py-3.5 whitespace-nowrap max-sm:pb-1.5';
    const basisCell = 'px-4 py-3.5 max-sm:col-span-2 max-sm:pt-0';
    const amountCell =
        'px-4 py-3.5 text-right font-mono whitespace-nowrap tabular-nums max-sm:col-start-2 max-sm:row-start-1 max-sm:pb-1.5';
    const slider =
        'h-7 min-w-0 flex-1 cursor-pointer accent-primary dark:accent-chart-1 dark:[color-scheme:dark]';

    return (
        <div>
            <div
                ref={windowRef}
                className="mx-auto mt-12 max-w-4xl overflow-hidden rounded-2xl border border-foreground/10 bg-background text-left text-foreground shadow-2xl"
            >
                <div
                    className="flex h-11 items-center gap-2 border-b border-border bg-muted px-3.5"
                    aria-hidden="true"
                >
                    <span className="size-3 rounded-full bg-destructive" />
                    <span className="size-3 rounded-full bg-warning" />
                    <span className="size-3 rounded-full bg-success" />
                </div>
                <div className="flex items-center justify-between gap-3 border-b border-border px-3.5 py-2.5 text-xs text-foreground/70">
                    <span className="rounded-md border border-primary/35 bg-primary/10 px-2.5 py-1 font-medium text-primary dark:border-chart-1/35 dark:bg-chart-1/10 dark:text-chart-1">
                        Monthly
                    </span>
                    <span>OTA commission 18–25%</span>
                </div>
                <table className="w-full table-fixed border-collapse text-sm max-sm:block">
                    <thead className="max-sm:block">
                        <tr className="border-b border-border bg-muted/50 text-left text-xs font-medium tracking-wider text-foreground/55 uppercase max-sm:grid max-sm:grid-cols-[1fr_auto]">
                            <th
                                scope="col"
                                className="w-11 border-r border-border px-2 py-2.5 text-right font-mono font-normal max-sm:hidden"
                            >
                                #
                            </th>
                            <th
                                scope="col"
                                className="px-4 py-2.5 font-medium sm:w-52"
                            >
                                Item
                            </th>
                            <th
                                scope="col"
                                className="px-4 py-2.5 font-medium max-sm:hidden"
                            >
                                Basis
                            </th>
                            <th
                                scope="col"
                                className="px-4 py-2.5 text-right font-mono font-medium sm:w-36"
                            >
                                Amount (RM)
                            </th>
                        </tr>
                    </thead>
                    <tbody className="max-sm:block">
                        <tr className={row}>
                            <td className={numberCell}>1</td>
                            <td className={itemCell}>
                                <label htmlFor={revenueId}>
                                    Monthly OTA revenue
                                </label>
                            </td>
                            <td className={basisCell}>
                                <div className="flex items-center gap-3">
                                    <input
                                        id={revenueId}
                                        type="range"
                                        min={revenueLimits.min}
                                        max={revenueLimits.max}
                                        step={revenueLimits.step}
                                        value={revenue}
                                        onChange={(event) =>
                                            setRevenue(
                                                Number(event.target.value),
                                            )
                                        }
                                        aria-valuetext={`RM ${revenue.toLocaleString('en-MY')}`}
                                        className={slider}
                                    />
                                    <span
                                        className="w-12 text-right font-mono text-xs font-medium"
                                        aria-hidden="true"
                                    >
                                        {revenue / 1000}k
                                    </span>
                                </div>
                            </td>
                            <td className={amountCell}>
                                {ledgerMoney(revenue)}
                            </td>
                        </tr>
                        <tr className={row}>
                            <td className={numberCell}>2</td>
                            <td className={itemCell}>
                                <label htmlFor={shareId}>Moved to direct</label>
                            </td>
                            <td className={basisCell}>
                                <div className="flex items-center gap-3">
                                    <input
                                        id={shareId}
                                        type="range"
                                        min={shareLimits.min}
                                        max={shareLimits.max}
                                        step={shareLimits.step}
                                        value={share}
                                        onChange={(event) =>
                                            setShare(Number(event.target.value))
                                        }
                                        aria-valuetext={`${share}% moved to direct`}
                                        className={slider}
                                    />
                                    <span
                                        className="w-12 text-right font-mono text-xs font-medium"
                                        aria-hidden="true"
                                    >
                                        {share}%
                                    </span>
                                </div>
                            </td>
                            <td className={amountCell}>{ledgerMoney(moved)}</td>
                        </tr>
                        <tr className={row}>
                            <td className={numberCell}>3</td>
                            <td className={itemCell}>OTA commission, low</td>
                            <td className={`${basisCell} text-foreground/60`}>
                                18% of line 2
                            </td>
                            <td className={amountCell}>
                                {ledgerMoney(saveLow)}
                            </td>
                        </tr>
                        <tr className={row}>
                            <td className={numberCell}>4</td>
                            <td className={itemCell}>OTA commission, high</td>
                            <td className={`${basisCell} text-foreground/60`}>
                                25% of line 2
                            </td>
                            <td className={amountCell}>
                                {ledgerMoney(saveHigh)}
                            </td>
                        </tr>
                        <tr className="bg-primary/6 max-sm:block dark:bg-chart-1/8">
                            <td className="border-r border-border max-sm:hidden" />
                            <td className="px-4 pt-5 pb-1.5 font-medium max-sm:block sm:pb-5">
                                OTA commission you keep each month
                            </td>
                            <td
                                colSpan={2}
                                className="px-4 pt-1.5 pb-5 text-right max-sm:block max-sm:text-left sm:pt-5"
                            >
                                <output
                                    htmlFor={`${revenueId} ${shareId}`}
                                    aria-live="off"
                                    className="inline-block border-b-3 border-double border-current pb-1 font-heading text-2xl font-medium tracking-tight whitespace-nowrap text-primary tabular-nums sm:text-4xl dark:text-chart-1"
                                >
                                    RM{' '}
                                    {Math.round(saveLow).toLocaleString(
                                        'en-MY',
                                    )}{' '}
                                    –{' '}
                                    {Math.round(saveHigh).toLocaleString(
                                        'en-MY',
                                    )}
                                </output>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p className="mx-auto mt-5 max-w-2xl text-center text-xs leading-relaxed opacity-65">
                Example based on moving {share}% of OTA revenue to direct
                bookings, compared with 18–25% OTA commission. Direct channel
                fees apply. Final pricing may differ.
            </p>
        </div>
    );
}
