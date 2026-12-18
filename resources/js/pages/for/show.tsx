import { AudiencePage } from '@/components/landing/audience-page';
import { findAudience } from '@/components/landing/audiences';

// The route only matches known slugs (routes/web.php), so the lookup always hits.
export default function AudienceShow({ slug }: { slug: string }) {
    const audience = findAudience(slug);

    return audience ? <AudiencePage audience={audience} /> : null;
}
