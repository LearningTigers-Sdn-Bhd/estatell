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

/** The columns of the navbar's Services menu, in order. */
export const menuGroups = [
    { key: 'sell', label: 'Sell rooms' },
    { key: 'run', label: 'Run your hotel' },
    { key: 'guests', label: 'Guests' },
] as const;

export type MenuGroup = (typeof menuGroups)[number]['key'];

export type Service = {
    visual: Visual;
    slug: string;
    /** Where the service sits in the navbar's Services menu. `icon` names an icon in menu-icons.ts. */
    menu: { group: MenuGroup; icon: string; line: string };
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
    /** Slugs shown first in their group under "More Estatell services", closest match first. */
    related: string[];
};

export const services = data as Service[];

/** The services of one menu column, in the file's order. */
export const servicesInGroup = (group: MenuGroup) =>
    services.filter((service) => service.menu.group === group);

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
