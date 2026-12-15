import { useEffect } from 'react';
import { Channels } from '@/components/landing/channels';
import { CheckinModules } from '@/components/landing/checkin-modules';
import { Closing } from '@/components/landing/closing';
import { Concierge } from '@/components/landing/concierge';
import { Hero } from '@/components/landing/hero';
import { Navbar } from '@/components/landing/navbar';
import { PlansSteps } from '@/components/landing/plans-steps';
import { Platform } from '@/components/landing/platform';
import { PricingEngine } from '@/components/landing/pricing-engine';
import { SavingsCalculator } from '@/components/landing/savings-calculator';
import { PageMeta, useSiteUrl } from '@/components/landing/seo';

const description =
    'Run your hotel in Malaysia from one system: PMS, Channel Manager and Booking Engine, with AI, automation and self-service on top.';

export default function Landing() {
    const siteUrl = useSiteUrl();

    // Nav links and the logo scroll smoothly on this page only; reduced motion keeps the instant jump.
    useEffect(() => {
        const classes = ['scroll-smooth', 'motion-reduce:scroll-auto'];

        document.documentElement.classList.add(...classes);
        // Fetch the footer logo font now, so it is ready when the footer scrolls into view.
        void document.fonts.load('400 1em "Archivo Black"');

        return () => document.documentElement.classList.remove(...classes);
    }, []);

    return (
        <>
            <PageMeta
                title="Hotel PMS, Channel Manager and Booking Engine in Malaysia"
                description={description}
                keywords={[
                    'hotel PMS Malaysia',
                    'hotel channel manager Malaysia',
                    'hotel booking engine Malaysia',
                    'hotel management software Malaysia',
                    'Estatell',
                ]}
                path="/"
                nodes={[
                    {
                        '@type': 'WebSite',
                        name: 'Estatell',
                        url: `${siteUrl}/`,
                        publisher: { '@id': `${siteUrl}/#organization` },
                    },
                ]}
            />
            <Navbar />
            <main id="top" tabIndex={-1}>
                <Hero />
                <Platform />
                <Channels />
                <Concierge />
                <SavingsCalculator />
                <PricingEngine />
                <CheckinModules />
                <PlansSteps />
                <Closing />
            </main>
        </>
    );
}
