import data from './audiences.json';
import type { Visual } from './services';

// The copy for the /for/* pages lives in audiences.json. PHP reads the same
// file for the routes, sitemap.xml and llms.txt (app/Services/Landing/AudiencePages.php),
// so adding a page means adding one entry there and nothing else.
// Facts come from the service pages and docs/. No statistics or customer claims.

/** A link to a /services/* page, so each audience page sends readers to the services it names. */
type ServiceLink = { slug: string; label: string };

export type Audience = {
    slug: string;
    /** The row in the navbar's Who it's for menu. `icon` names an icon in navbar.tsx. */
    menu: { icon: string; line: string };
    name: string;
    metaTitle: string;
    description: string;
    keywords: string[];
    headline: [string, string];
    blurb: string;
    answer: string;
    visual: Extract<Visual, { type: 'photo' }>;
    /** A day at this kind of property, morning to night. */
    day: {
        title: string;
        steps: {
            time: string;
            title: string;
            body: string;
            link?: ServiceLink;
        }[];
    };
    /** The one part that sets this kind of property apart. */
    special: {
        title: string;
        intro: string;
        points: { title: string; body: string; link?: ServiceLink }[];
    };
    /** The savings calculator: its heading and the monthly OTA revenue the slider starts at, in MYR. */
    savings: { title: string; intro: string; revenue: number };
    faqs: { q: string; a: string }[];
    /** Service slugs listed at the end, closest match first. */
    related: string[];
};

export const audiences = data as Audience[];

export const findAudience = (slug: string) =>
    audiences.find((audience) => audience.slug === slug);
