import { Head, usePage } from '@inertiajs/react';

/**
 * The picture shown when a link is shared: public/images/share/{name}.jpg, always 1200 x 630, or a full URL with its
 * own size (a blog post's cover).
 */
type ShareImage =
    | { name: string; alt: string }
    | { url: string; alt: string; width: number; height: number };

const defaultImage: ShareImage = {
    name: 'home',
    alt: 'Estatell. Your hotel. One connected core.',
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
    const [imageWidth, imageHeight] =
        'url' in image ? [image.width, image.height] : [1200, 630];
    const graph = {
        '@context': 'https://schema.org',
        '@graph': [organizationNode(siteUrl), ...nodes],
    };

    return (
        <Head title={fullTitle}>
            <meta name="description" content={description} />
            <link rel="canonical" href={url} />
            <meta property="og:type" content={type} />
            <meta property="og:site_name" content="Estatell" />
            <meta property="og:title" content={fullTitle} />
            <meta property="og:description" content={description} />
            <meta property="og:url" content={url} />
            <meta property="og:image" content={imageUrl} />
            <meta property="og:image:width" content={String(imageWidth)} />
            <meta property="og:image:height" content={String(imageHeight)} />
            <meta property="og:image:alt" content={image.alt} />
            <meta name="twitter:card" content="summary_large_image" />
            <script type="application/ld+json">
                {JSON.stringify(graph).replace(/</g, '\\u003c')}
            </script>
        </Head>
    );
}
