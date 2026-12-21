import { cn } from '@/lib/utils';

const linkClass = 'underline-offset-4 hover:text-foreground hover:underline';

/** The credit Geoapify's free plan and OpenStreetMap ask for. Show it wherever a road distance shows. */
export function RoadDistanceCredit({ className }: { className?: string }) {
    return (
        <p className={cn('text-xs text-muted-foreground', className)}>
            <a
                href="https://www.geoapify.com/"
                target="_blank"
                rel="noopener noreferrer"
                className={linkClass}
            >
                Powered by Geoapify
            </a>
            {' · '}
            <a
                href="https://www.openstreetmap.org/copyright"
                target="_blank"
                rel="noopener noreferrer"
                className={linkClass}
            >
                © OpenStreetMap contributors
            </a>
        </p>
    );
}
