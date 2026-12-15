import data from './services.json';

// The copy for the /services/* pages lives in services.json. PHP reads the same
// file for the routes, sitemap.xml and llms.txt (app/Services/Landing/ServicePages.php),
// so adding a service means adding one entry there and nothing else.
// Facts come from the landing page and docs/. No statistics or customer claims.

// What sits beside the headline. Photos are existing landing images; the rest are drawn in service-visuals.tsx.
export type Visual =
    | { type: 'photo'; src: string; alt: string; width: number; height: number }
    | { type: 'pin' }
    | { type: 'chat' }
    | { type: 'sync' }
    | { type: 'phone' };

export type Service = {
    visual: Visual;
    slug: string;
    name: string;
    metaTitle: string;
    description: string;
    keywords: string[];
    headline: [string, string];
    answer: string;
    featuresTitle: string;
    /** A link points at another service page, so related pages support each other in search. */
    features: {
        title: string;
        body: string;
        link?: { slug: string; label: string };
    }[];
    flow?: { title: string; steps: { title: string; body: string }[] };
    catalogue?: {
        title: string;
        intro: string;
        groups: {
            title: string;
            models: { name: string; image: string }[];
        }[];
    };
    faqs: { q: string; a: string }[];
    blurb: string;
    /** Slugs shown first under "More Estatell services", closest match first. */
    related: string[];
};

export const services = data as Service[];

export const findService = (slug: string) =>
    services.find((service) => service.slug === slug);

/** Every other service, with the related ones first. */
export function otherServices(service: Service): Service[] {
    const rank = ({ slug }: Service) => {
        const index = service.related.indexOf(slug);

        return index === -1 ? service.related.length : index;
    };

    return services
        .filter(({ slug }) => slug !== service.slug)
        .sort((a, b) => rank(a) - rank(b));
}
