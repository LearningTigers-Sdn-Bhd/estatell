import { ArrowUpRight, Moon, Sun, Sunrise, Sunset } from 'lucide-react';
import type { Audience } from './audiences';
import { LandingAccordion } from './accordion';
import { Closing } from './closing';
import { RecommendedServices } from './more-services';
import { Navbar } from './navbar';
import { PageMeta, useSiteUrl } from './seo';
import { SavingsLedger } from './savings-calculator';
import { Numeral } from './service-page';
import { findService, type Service } from './services';
import { Container } from './ui';
import { useHeroTimeline, useStaggerReveal } from './use-reveal';

// What a crawler or answer engine needs beyond the Organization: who the page
// is for, where it sits in the site, and the questions it answers.
function schemaNodes(audience: Audience, siteUrl: string, url: string) {
    return [
        {
            '@type': 'WebPage',
            name: audience.metaTitle,
            description: audience.description,
            url,
            about: { '@id': `${siteUrl}/#organization` },
            audience: { '@type': 'Audience', audienceType: audience.name },
        },
        {
            '@type': 'BreadcrumbList',
            itemListElement: [
                {
                    '@type': 'ListItem',
                    position: 1,
                    name: 'Estatell',
                    item: siteUrl,
                },
                {
                    '@type': 'ListItem',
                    position: 2,
                    name: audience.name,
                    item: url,
                },
            ],
        },
        {
            '@type': 'FAQPage',
            mainEntity: audience.faqs.map((faq) => ({
                '@type': 'Question',
                name: faq.q,
                acceptedAnswer: { '@type': 'Answer', text: faq.a },
            })),
        },
    ];
}

// On the dark forest band the primary green has too little contrast, so links there use chart-1, like the hero.
function ServiceLink({
    link,
    onDark = false,
}: {
    link: { slug: string; label: string };
    onDark?: boolean;
}) {
    return (
        <a
            href={`/services/${link.slug}`}
            className={`mt-1 inline-flex min-h-11 items-center gap-1 font-medium underline underline-offset-4 hover:text-foreground focus-visible:outline-ring ${onDark ? 'text-chart-1' : 'text-primary'}`}
        >
            {link.label}
            <ArrowUpRight className="size-4" aria-hidden="true" />
        </a>
    );
}

const pad = 'py-12 sm:py-16 lg:py-24';

/** The icon on an "A day at" card, from the hour of its "HH:MM" time. */
function timeIcon(time: string) {
    const hour = Number(time.slice(0, 2));

    if (hour < 10) {
        return Sunrise;
    }

    if (hour < 18) {
        return Sun;
    }

    return hour < 20 ? Sunset : Moon;
}

export function AudiencePage({ audience }: { audience: Audience }) {
    const siteUrl = useSiteUrl();
    const path = `/for/${audience.slug}`;
    const audienceWord = audience.name.toLowerCase();
    const services = audience.related
        .map(findService)
        .filter((service): service is Service => service !== undefined);
    const heroRef = useHeroTimeline();
    const dayRef = useStaggerReveal(0.12);
    const specialRef = useStaggerReveal(0.08);

    return (
        <>
            <PageMeta
                title={audience.metaTitle}
                description={audience.description}
                keywords={audience.keywords}
                path={path}
                image={{
                    name: `for-${audience.slug}`,
                    alt: `Estatell ${audience.headline.join(' ')}`,
                }}
                nodes={schemaNodes(audience, siteUrl, `${siteUrl}${path}`)}
            />
            <Navbar />
            <main id="top" tabIndex={-1}>
                {/* Dark in both modes, like the home hero. The photo starts under the navbar (top-18): full width below lg, the right 7/12 from lg. */}
                <section
                    aria-labelledby="audience-heading"
                    className="dark relative isolate h-150 overflow-hidden bg-background text-foreground sm:h-140 lg:h-150"
                >
                    <div className="absolute inset-x-0 top-18 bottom-0 lg:left-auto lg:w-7/12">
                        <img
                            src={audience.visual.src}
                            alt={audience.visual.alt}
                            width={audience.visual.width}
                            height={audience.visual.height}
                            loading="eager"
                            fetchPriority="high"
                            className="size-full object-cover"
                        />
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 bg-gradient-to-t from-background from-28% via-background/65 via-52% to-background/20 sm:hidden"
                        />
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 hidden bg-gradient-to-r from-background/95 via-background/65 to-background/15 sm:block lg:hidden"
                        />
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 hidden bg-gradient-to-t from-background via-transparent to-background/20 sm:block lg:hidden"
                        />
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 hidden bg-gradient-to-r from-background via-background/65 via-30% to-background/5 lg:block"
                        />
                        <div
                            aria-hidden="true"
                            className="absolute inset-0 hidden bg-gradient-to-t from-background/70 to-transparent to-45% lg:block"
                        />
                    </div>
                    <div
                        ref={heroRef}
                        className="relative mx-auto flex h-full w-full max-w-6xl flex-col justify-end px-5 pt-18 pb-18 sm:px-8 sm:pb-22 lg:grid lg:grid-cols-2 lg:items-center lg:pb-8"
                    >
                        <div className="min-w-0">
                            <nav
                                data-hero-eyebrow
                                aria-label="Breadcrumb"
                                className="text-sm text-foreground/75"
                            >
                                <ol className="flex flex-wrap items-center gap-x-2">
                                    <li>
                                        <a
                                            href="/"
                                            className="inline-flex min-h-11 items-center hover:text-foreground"
                                        >
                                            Estatell
                                        </a>
                                    </li>
                                    <li aria-hidden="true">/</li>
                                    <li
                                        aria-current="page"
                                        className="text-foreground"
                                    >
                                        {audience.name}
                                    </li>
                                </ol>
                            </nav>
                            <h1
                                id="audience-heading"
                                data-hero-headline
                                className="mt-4 text-[clamp(2.75rem,8vw,5.5rem)] leading-[0.95] font-medium tracking-tighter text-balance"
                            >
                                {audience.headline[0]}
                                <br />
                                <span className="text-chart-1">
                                    {audience.headline[1]}
                                </span>
                            </h1>
                            <p
                                data-hero-lede
                                className="mt-6 max-w-md text-base leading-relaxed text-foreground/80 sm:text-lg"
                            >
                                {audience.blurb}
                            </p>
                        </div>
                    </div>
                </section>

                {/* Dark mode: a card pulled 2rem over the banner, like the home page Platform section. The banner's bottom padding leaves room for it. */}
                <section
                    aria-labelledby="answer-heading"
                    className={`${pad} dark:relative dark:-mt-8 dark:rounded-t-4xl dark:border-t dark:border-border dark:bg-card`}
                >
                    <Container>
                        <div className="grid gap-6 lg:grid-cols-[0.35fr_1fr] lg:gap-16">
                            <h2
                                id="answer-heading"
                                className="text-sm font-medium text-foreground/70"
                            >
                                The short answer
                            </h2>
                            <p className="max-w-4xl text-2xl leading-snug font-medium tracking-tight text-balance sm:text-3xl lg:text-4xl">
                                {audience.answer}
                            </p>
                        </div>
                    </Container>
                </section>

                <section
                    aria-labelledby="day-heading"
                    className="dark bg-background py-16 text-foreground sm:py-20 lg:py-28"
                >
                    <Container>
                        <h2
                            id="day-heading"
                            className="max-w-2xl text-4xl leading-none font-medium tracking-tighter text-balance sm:text-6xl"
                        >
                            {audience.day.title}
                        </h2>
                        <div ref={dayRef} className="mt-12">
                            {/* Below lg the cards swipe sideways, so the section stays one card tall. */}
                            <ol className="-mr-5 flex snap-x snap-mandatory gap-4 overflow-x-auto pr-5 pb-2 sm:-mr-8 sm:pr-8 lg:mr-0 lg:grid lg:grid-cols-4 lg:overflow-visible lg:pr-0 lg:pb-0">
                                {audience.day.steps.map((step, index) => {
                                    const TimeIcon = timeIcon(step.time);

                                    return (
                                        <li
                                            key={step.time}
                                            data-stagger
                                            className={`relative flex min-h-80 shrink-0 basis-4/5 snap-start flex-col overflow-hidden rounded-3xl border p-6 sm:basis-2/5 lg:basis-auto ${index === 0 ? 'border-chart-1/35 bg-chart-1/12' : 'border-foreground/10 bg-foreground/5'}`}
                                        >
                                            <span className="inline-flex size-10 items-center justify-center rounded-full bg-foreground/10 text-chart-1">
                                                <TimeIcon
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                            <p className="absolute top-2.5 right-4 font-heading text-6xl leading-none font-medium tracking-tighter text-transparent tabular-nums [-webkit-text-stroke:1px_color-mix(in_oklch,var(--foreground)_30%,transparent)]">
                                                {step.time}
                                            </p>
                                            <h3 className="mt-auto pt-12 text-xl font-medium tracking-tight text-balance">
                                                {step.title}
                                            </h3>
                                            <p className="mt-3 text-sm leading-relaxed text-foreground/75">
                                                {step.body}
                                            </p>
                                            {step.link && (
                                                <ServiceLink
                                                    link={step.link}
                                                    onDark
                                                />
                                            )}
                                        </li>
                                    );
                                })}
                            </ol>
                        </div>
                    </Container>
                </section>

                <section
                    aria-labelledby="special-heading"
                    className={`bg-muted ${pad}`}
                >
                    <Container>
                        <div className="grid gap-6 lg:grid-cols-[1.2fr_0.8fr] lg:items-end lg:gap-16">
                            <h2
                                id="special-heading"
                                className="text-4xl leading-none font-medium tracking-tighter text-balance sm:text-6xl"
                            >
                                {audience.special.title}
                            </h2>
                            <p className="max-w-md text-base leading-relaxed text-foreground/70">
                                {audience.special.intro}
                            </p>
                        </div>
                        <div ref={specialRef} className="mt-10 sm:mt-14">
                            <ul className="border-b border-border">
                                {audience.special.points.map((point, index) => (
                                    <li
                                        key={point.title}
                                        data-stagger
                                        className="group grid items-baseline gap-x-8 gap-y-3 border-t border-border py-7 transition-colors hover:bg-background/60 sm:grid-cols-[5rem_1fr_1.2fr] lg:grid-cols-[8rem_1fr_1.3fr] lg:py-10"
                                    >
                                        <Numeral
                                            value={index + 1}
                                            className="text-4xl lg:text-6xl"
                                        />
                                        <h3 className="text-2xl font-medium tracking-tight text-balance lg:text-3xl">
                                            {point.title}
                                        </h3>
                                        <div className="max-w-lg text-base leading-relaxed text-foreground/70">
                                            <p>{point.body}</p>
                                            {point.link && (
                                                <ServiceLink
                                                    link={point.link}
                                                />
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </Container>
                </section>

                {/* Near-black in light mode, card in dark mode, so it differs from the grey special part above and the FAQ below. The window inside follows the mode. */}
                <section
                    id="savings"
                    aria-labelledby="savings-heading"
                    className="relative isolate scroll-mt-24 overflow-hidden bg-foreground py-16 text-background sm:py-20 lg:py-28 dark:bg-card dark:text-foreground"
                >
                    <div
                        aria-hidden="true"
                        className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_55%_50%_at_50%_100%,var(--chart-1),transparent_70%)] opacity-20"
                    />
                    <Container>
                        <div className="text-center">
                            <h2
                                id="savings-heading"
                                className="mx-auto max-w-3xl text-4xl leading-none font-medium tracking-tighter text-balance sm:text-6xl"
                            >
                                {audience.savings.title}
                            </h2>
                            <p className="mx-auto mt-6 max-w-md text-base leading-relaxed opacity-75">
                                {audience.savings.intro}
                            </p>
                        </div>
                        <SavingsLedger
                            key={audience.slug}
                            defaultRevenue={audience.savings.revenue}
                        />
                    </Container>
                </section>

                <section
                    id="faq"
                    aria-labelledby="faq-heading"
                    className="scroll-mt-24 py-20 sm:py-24 lg:py-32"
                >
                    <Container>
                        <div className="grid gap-10 lg:grid-cols-[0.8fr_1.2fr] lg:gap-20">
                            <h2
                                id="faq-heading"
                                className="text-4xl leading-none font-medium tracking-tighter text-balance sm:text-6xl lg:sticky lg:top-28 lg:self-start"
                            >
                                Questions from {audienceWord}
                            </h2>
                            <LandingAccordion
                                size="lg"
                                className="border-t border-border"
                                items={audience.faqs.map((faq) => ({
                                    title: faq.q,
                                    body: (
                                        <p className="max-w-xl pr-10 pb-7 text-base leading-relaxed text-foreground/70">
                                            {faq.a}
                                        </p>
                                    ),
                                }))}
                            />
                        </div>
                    </Container>
                </section>

                <RecommendedServices
                    title={`Estatell recommended services for ${audienceWord}`}
                    services={services}
                />

                <Closing />
            </main>
        </>
    );
}
