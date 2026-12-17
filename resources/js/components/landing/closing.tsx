import { useEffect, useId, useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowRight, MessageCircle, Copy, Check } from 'lucide-react';
import { audiences } from './audiences';
import { menuGroups, servicesInGroup } from './services';
import { useScrollReveal, useScrollRise } from './use-reveal';
import { contact, privacy, terms } from '@/routes';
import { index as blog } from '@/routes/blog';

const whatsappUrl =
    'https://wa.me/601162023988?text=%5Bweb%5D-Hi-I-would-like-to-know-more-about-Estatell';

const contacts = [
    {
        label: 'WhatsApp',
        value: '+6011-6202 3988',
        copy: '+601162023988',
        href: whatsappUrl,
    },
    {
        label: 'Email',
        value: 'hello@estatell.com',
        copy: 'hello@estatell.com',
        href: 'mailto:hello@estatell.com',
    },
    {
        label: 'Register',
        value: 'estatell.com/register',
        copy: 'https://estatell.com/register',
        href: 'https://estatell.com/register',
    },
];

const serviceColumns = menuGroups.map((group) => ({
    label: group.label,
    links: servicesInGroup(group.key).map((service) => ({
        label: service.name,
        href: `/services/${service.slug}`,
    })),
}));

const audienceLinks = audiences.map((audience) => ({
    label: audience.name,
    href: `/for/${audience.slug}`,
}));

const footerLink =
    'inline-flex min-h-11 items-center text-foreground/80 transition-colors hover:text-foreground motion-reduce:transition-none xl:min-h-9';

export function Closing() {
    const copyRef = useScrollReveal();
    const wordmarkRef = useScrollRise();

    return (
        <>
            {/* CTA section */}
            <section
                id="contact"
                aria-labelledby="contact-heading"
                className="grid scroll-mt-24 bg-muted text-foreground md:grid-cols-[1.15fr_0.85fr] dark:bg-card"
            >
                <div className="flex flex-col justify-center px-5 py-14 sm:px-8 md:py-20 lg:px-12 lg:py-28">
                    <div ref={copyRef}>
                        <h2
                            id="contact-heading"
                            className="text-[clamp(2.5rem,12vw,3rem)] leading-none font-medium tracking-tighter sm:text-6xl lg:text-8xl 2xl:text-9xl"
                        >
                            Less OTA.
                            <br />
                            <span className="text-primary dark:text-chart-1">
                                More direct.
                            </span>
                        </h2>
                        <p className="mt-6 max-w-md text-base leading-relaxed text-foreground/75 lg:mt-8">
                            Lower your OTA dependency. Grow your net revenue
                            with a core built for independent and boutique
                            hotels, and architected to scale to hotel groups.
                        </p>
                        <div className="mt-8 flex flex-wrap items-center gap-4 sm:gap-6">
                            <a
                                href="https://estatell.com/register"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-14 w-full items-center justify-center gap-8 rounded-full bg-primary px-7 py-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-foreground hover:text-background motion-reduce:transition-none sm:w-auto dark:bg-chart-1 dark:text-background dark:hover:bg-foreground"
                            >
                                Register today
                                <span className="sr-only">
                                    {' '}
                                    (opens in a new tab)
                                </span>
                                <ArrowRight
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </a>
                            <a
                                href={whatsappUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex min-h-12 w-full items-center justify-center gap-3 px-1 py-3 text-sm font-medium underline decoration-foreground/25 underline-offset-8 transition-colors hover:text-primary hover:decoration-primary motion-reduce:transition-none sm:w-auto dark:hover:text-chart-1 dark:hover:decoration-chart-1"
                            >
                                <MessageCircle
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Chat on WhatsApp
                                <span className="sr-only">
                                    {' '}
                                    (opens in a new tab)
                                </span>
                            </a>
                        </div>
                    </div>
                </div>
                <div className="relative h-64 sm:h-80 md:h-auto">
                    <img
                        src="/images/landing/for-boutique-hotels.webp"
                        alt=""
                        width={1374}
                        height={1145}
                        loading="lazy"
                        className="absolute inset-0 size-full object-cover"
                    />
                </div>
            </section>

            {/* Footer */}
            <footer className="dark overflow-hidden bg-footer pb-[env(safe-area-inset-bottom)] text-sm text-foreground">
                <div className="px-5 pt-14 sm:px-8 lg:px-12 lg:pt-18">
                    <div className="grid grid-cols-2 gap-x-5 gap-y-9 md:grid-cols-3 xl:grid-cols-[1.7fr_repeat(5,1fr)] xl:gap-x-10">
                        <div className="col-span-full md:grid md:grid-cols-subgrid xl:col-span-1 xl:block">
                            <h2 className="col-span-full mb-2 font-medium text-chart-1">
                                Talk to us
                            </h2>
                            {contacts.map((contact) => (
                                <div
                                    key={contact.label}
                                    className="flex min-w-0 items-center justify-between gap-3 py-1 xl:max-w-xs"
                                >
                                    <a
                                        href={contact.href}
                                        target={
                                            contact.href.startsWith('http')
                                                ? '_blank'
                                                : undefined
                                        }
                                        rel="noopener noreferrer"
                                        className="flex min-h-11 min-w-0 flex-col justify-center transition-colors hover:text-chart-1 motion-reduce:transition-none"
                                    >
                                        <span className="text-xs text-foreground/80">
                                            {contact.label}
                                        </span>
                                        <span className="mt-0.5 text-base font-medium [overflow-wrap:anywhere]">
                                            {contact.value}
                                        </span>
                                        {contact.href.startsWith('http') && (
                                            <span className="sr-only">
                                                {' '}
                                                (opens in a new tab)
                                            </span>
                                        )}
                                    </a>
                                    <CopyButton
                                        text={contact.copy}
                                        label={contact.label}
                                    />
                                </div>
                            ))}
                        </div>
                        {serviceColumns.map((column) => (
                            <FooterColumn
                                key={column.label}
                                label={column.label}
                            >
                                {column.links.map((link) => (
                                    <li key={link.href}>
                                        <a
                                            href={link.href}
                                            className={footerLink}
                                        >
                                            {link.label}
                                        </a>
                                    </li>
                                ))}
                            </FooterColumn>
                        ))}
                        <FooterColumn label="Who it’s for">
                            {audienceLinks.map((link) => (
                                <li key={link.href}>
                                    <a href={link.href} className={footerLink}>
                                        {link.label}
                                    </a>
                                </li>
                            ))}
                        </FooterColumn>
                        <FooterColumn label="Company">
                            <li>
                                <Link href={blog()} className={footerLink}>
                                    Blog
                                </Link>
                            </li>
                            <li>
                                <Link href={contact()} className={footerLink}>
                                    Contact Us
                                </Link>
                            </li>
                        </FooterColumn>
                        {/* Beside Company on a phone, its own row from md up. */}
                        <div className="text-foreground/80 md:col-span-full md:mt-3 md:flex md:flex-row-reverse md:items-center md:justify-between md:text-xs lg:mt-7">
                            <nav aria-labelledby="footer-legal">
                                <h2
                                    id="footer-legal"
                                    className="mb-2 font-medium text-chart-1 md:sr-only"
                                >
                                    Legal
                                </h2>
                                <ul className="md:flex md:gap-6">
                                    <li>
                                        <Link
                                            href={terms()}
                                            className={footerLink}
                                        >
                                            Terms and Conditions
                                        </Link>
                                    </li>
                                    <li>
                                        <Link
                                            href={privacy()}
                                            className={footerLink}
                                        >
                                            Privacy Policy
                                        </Link>
                                    </li>
                                </ul>
                            </nav>
                            <p className="flex min-h-11 items-center">
                                © {new Date().getFullYear()} Estatell
                            </p>
                        </div>
                    </div>
                </div>

                <div
                    ref={wordmarkRef}
                    className="mt-4 overflow-hidden px-5 pb-4 sm:px-8 sm:pb-6 lg:px-12 lg:pb-8"
                >
                    <div
                        data-rise
                        className="[container-type:inline-size] pt-4"
                    >
                        {/* 26.8cqw makes the letters reach both content edges; the shift cancels the font's uneven side gaps. */}
                        <p className="flex -translate-x-[0.028em] justify-center font-archivo-black text-[26.8cqw] leading-[0.78] font-normal tracking-tighter whitespace-nowrap text-footer [-webkit-text-stroke:2px_var(--foreground)] sm:[-webkit-text-stroke:4px_var(--foreground)]">
                            Estatell
                        </p>
                    </div>
                </div>
            </footer>
        </>
    );
}

function FooterColumn({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <nav aria-labelledby={id}>
            <h2 id={id} className="mb-2 font-medium text-chart-1">
                {label}
            </h2>
            <ul>{children}</ul>
        </nav>
    );
}

function CopyButton({ text, label }: { text: string; label: string }) {
    const [status, setStatus] = useState<'idle' | 'copied' | 'error'>('idle');

    useEffect(() => {
        if (status === 'idle') return;
        const timer = window.setTimeout(() => setStatus('idle'), 2000);
        return () => window.clearTimeout(timer);
    }, [status]);

    return (
        <>
            <button
                type="button"
                aria-label={`Copy ${label}`}
                onClick={async () => {
                    try {
                        await navigator.clipboard.writeText(text);
                        setStatus('copied');
                    } catch {
                        setStatus('error');
                    }
                }}
                className="flex size-11 shrink-0 items-center justify-center rounded-full text-foreground/80 transition-colors duration-200 hover:bg-muted hover:text-chart-1 motion-reduce:transition-none"
            >
                {status === 'copied' ? (
                    <Check
                        className="size-4"
                        strokeWidth={2.5}
                        aria-hidden="true"
                    />
                ) : (
                    <Copy className="size-4" aria-hidden="true" />
                )}
            </button>
            <span role="status" className="sr-only">
                {status === 'copied'
                    ? `${label} copied.`
                    : status === 'error'
                      ? `Could not copy ${label}. Select and copy the contact text instead.`
                      : ''}
            </span>
        </>
    );
}
