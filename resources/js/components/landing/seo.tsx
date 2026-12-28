import { Head, usePage } from '@inertiajs/react';

/**
 * The picture shown when a link is shared: public/images/share/{name}.jpg, always 1200 x 630, or a full URL (a blog
 * post's cover). A URL's size is not known here, so its size tags are left out and crawlers read the file.
 */
type ShareImage = { name: string; alt: string } | { url: string; alt: string };

const defaultImage: ShareImage = {
    name: 'home',
    alt: 'Estatell. Hotel PMS, channel manager and booking engine in one system.',
};

const brandSuffix = ' | Estatell';

/** Public pages write the brand themselves, with a capital E. Every other page gets the app name from app.tsx. */
export const hasBrand = (title: string) => title.endsWith(brandSuffix);

export function useSiteUrl() {
    return usePage().props.siteUrl;
}

/** The one Organization node every public page points at, so crawlers and answer engines resolve "Estatell" to a single entity. */
export function organizationNode(siteUrl: string) {
    return {
        '@type': 'Organization',
        '@id': `${siteUrl}/#organization`,
        name: 'Estatell',
        url: siteUrl,
        logo: `${siteUrl}/images/landing/estatell-logo.webp`,
        email: 'hello@estatell.com',
    };
}

type PageMetaProps = {
    /** Page title. The brand is added here, so leave it out. */
    title: string;
    description: string;
    /**
     * The search terms this page targets, written as a keywords meta tag. Google ignores that tag and Bing gives it
     * little weight; it is here because SEO tools report it. Rankings come from the title, description and page text.
     */
    keywords?: string[];
    /** Path of this page, for the canonical and og:url. */
    path: string;
    image?: ShareImage;
    /** `article` for a blog post. */
    type?: 'website' | 'article';
    /** JSON-LD nodes for this page. The site Organization is always included. */
    nodes?: object[];
};

/** Title, description, canonical, Open Graph, Twitter card and JSON-LD for a public page. */
export function PageMeta({
    title,
    description,
    keywords = [],
    path,
    image = defaultImage,
    type = 'website',
    nodes = [],
}: PageMetaProps) {
    const siteUrl = useSiteUrl();
    const url = `${siteUrl}${path}`;
    const fullTitle = `${title}${brandSuffix}`;
    const imageUrl =
        'url' in image
            ? image.url
            : `${siteUrl}/images/share/${image.name}.jpg`;
    const graph = {
        '@context': 'https://schema.org',
        '@graph': [organizationNode(siteUrl), ...nodes],
    };

    return (
        <Head title={fullTitle}>
            <meta name="description" content={description} />
            {keywords.length > 0 && (
                <meta name="keywords" content={keywords.join(', ')} />
            )}
            <link rel="canonical" href={url} />
            <meta property="og:type" content={type} />
            <meta property="og:site_name" content="Estatell" />
            <meta property="og:title" content={fullTitle} />
            <meta property="og:description" content={description} />
            <meta property="og:url" content={url} />
            <meta property="og:image" content={imageUrl} />
            {'name' in image && (
                <>
                    <meta property="og:image:width" content="1200" />
                    <meta property="og:image:height" content="630" />
                </>
            )}
            <meta property="og:image:alt" content={image.alt} />
            <meta name="twitter:card" content="summary_large_image" />
            <script type="application/ld+json">
                {JSON.stringify(graph).replace(/</g, '\\u003c')}
            </script>
        </Head>
    );
}
