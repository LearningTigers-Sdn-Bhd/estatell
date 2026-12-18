import { ArrowUpRight } from 'lucide-react';
import type { Audience } from './audiences';
import { Closing } from './closing';
import { Navbar } from './navbar';
import { PageMeta, useSiteUrl } from './seo';
import { SavingsEstimate } from './savings-calculator';
import { Numeral } from './service-page';
import { ServiceVisual } from './service-visuals';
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
                <section
                    aria-labelledby="audience-heading"
                    className="dark relative bg-brand-forest pt-28 pb-14 text-foreground sm:pt-36 sm:pb-20"
                >
                    <div
                        ref={heroRef}
                        className="relative mx-auto grid w-full max-w-6xl items-center gap-12 px-5 sm:px-8 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16"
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
                                className="mt-6 max-w-md text-lg leading-relaxed text-foreground/80"
                            >
                                {audience.blurb}
                            </p>
                        </div>
                        <div className="min-w-0">
                            <ServiceVisual visual={audience.visual} />
                        </div>
                    </div>
                </section>

                <section aria-labelledby="answer-heading" className={pad}>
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
                    className={`dark bg-brand-forest text-foreground ${pad}`}
                >
                    <Container>
                        <h2
                            id="day-heading"
                            className="max-w-2xl text-4xl leading-none font-medium tracking-tighter text-balance sm:text-6xl"
                        >
                            {audience.day.title}
                        </h2>
                        <div ref={dayRef} className="mt-12">
                            <ol className="grid gap-10 sm:grid-cols-2 lg:grid-cols-4 lg:gap-8">
                                {audience.day.steps.map((step) => (
                                    <li
                                        key={step.time}
                                        data-stagger
                                        className="border-t border-foreground/40 pt-6"
                                    >
                                        <p className="font-heading text-5xl leading-none font-medium text-chart-1 tabular-nums">
                                            {step.time}
                                        </p>
                                        <h3 className="mt-6 text-2xl font-medium tracking-tight text-balance">
                                            {step.title}
                                        </h3>
                                        <p className="mt-3 max-w-xs text-base leading-relaxed text-foreground/75">
                                            {step.body}
                                        </p>
                                        {step.link && (
                                            <ServiceLink
                                                link={step.link}
                                                onDark
                                            />
                                        )}
                                    </li>
                                ))}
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

                <section
                    id="savings"
                    aria-labelledby="savings-heading"
                    className={`dark scroll-mt-24 bg-background text-foreground ${pad}`}
                >
                    <Container>
                        <div className="grid items-center gap-10 lg:grid-cols-[0.85fr_1.15fr] lg:gap-16">
                            <div>
                                <h2
                                    id="savings-heading"
                                    className="text-4xl leading-none font-medium tracking-tighter text-balance sm:text-6xl"
                                >
                                    {audience.savings.title}
                                </h2>
                                <p className="mt-6 max-w-md text-base leading-relaxed text-foreground/75">
                                    {audience.savings.intro}
                                </p>
                            </div>
                            <SavingsEstimate
                                key={audience.slug}
                                defaultRevenue={audience.savings.revenue}
                            />
                        </div>
                    </Container>
                </section>

                <section
                    id="faq"
                    aria-labelledby="faq-heading"
                    className={`scroll-mt-24 ${pad}`}
                >
                    <Container>
                        <div className="grid gap-10 lg:grid-cols-[0.8fr_1.2fr] lg:gap-20">
                            <h2
                                id="faq-heading"
                                className="text-4xl leading-none font-medium tracking-tighter text-balance sm:text-6xl lg:sticky lg:top-28 lg:self-start"
                            >
                                Questions from {audienceWord}
                            </h2>
                            <div className="border-t border-foreground">
                                {audience.faqs.map((faq, index) => (
                                    <details
                                        key={faq.q}
                                        name="audience-faq"
                                        open={index === 0}
                                        className="group border-b border-border"
                                    >
                                        <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-6 py-6 text-xl font-medium tracking-tight transition-colors group-open:text-primary hover:text-primary focus-visible:outline-ring sm:text-2xl [&::-webkit-details-marker]:hidden">
                                            <h3 className="text-balance">
                                                {faq.q}
                                            </h3>
                                            <span
                                                aria-hidden="true"
                                                className="text-3xl leading-none font-normal transition-transform duration-200 group-open:rotate-45 motion-reduce:transition-none"
                                            >
                                                +
                                            </span>
                                        </summary>
                                        <p className="max-w-xl pr-10 pb-7 text-base leading-relaxed text-foreground/70">
                                            {faq.a}
                                        </p>
                                    </details>
                                ))}
                            </div>
                        </div>
                    </Container>
                </section>

                <section
                    aria-labelledby="services-heading"
                    className={`bg-muted ${pad}`}
                >
                    <Container>
                        <h2
                            id="services-heading"
                            className="text-sm font-medium text-foreground/70"
                        >
                            Estatell recommended services for {audienceWord}
                        </h2>
                        <ul className="mt-6 border-b border-foreground">
                            {services.map((item) => (
                                <li
                                    key={item.slug}
                                    className="border-t border-foreground"
                                >
                                    <a
                                        href={`/services/${item.slug}`}
                                        className="group grid min-h-11 grid-cols-[1fr_auto] items-center gap-x-6 py-6 focus-visible:outline-ring sm:py-8 md:grid-cols-[1.3fr_1fr_auto]"
                                    >
                                        <span className="text-4xl leading-none font-medium tracking-tighter transition-colors group-hover:text-primary sm:text-6xl">
                                            {item.name}
                                        </span>
                                        <span className="hidden max-w-xs text-sm leading-relaxed text-foreground/70 md:block">
                                            {item.blurb}
                                        </span>
                                        <ArrowUpRight
                                            className="size-7 shrink-0 transition-transform duration-300 group-hover:translate-x-1 group-hover:-translate-y-1 motion-reduce:transition-none sm:size-10"
                                            aria-hidden="true"
                                        />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </Container>
                </section>

                <Closing />
            </main>
        </>
    );
}
