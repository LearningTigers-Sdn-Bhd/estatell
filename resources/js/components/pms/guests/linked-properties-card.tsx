import { Building2, Link2 } from 'lucide-react';
import {
    HoverCard,
    HoverCardContent,
    HoverCardTrigger,
} from '@/components/ui/hover-card';
import { joinNames } from '@/lib/join-names';

/**
 * A link icon beside the name of a guest who is also at other properties of the group, with a hover card that lists
 * them. Nothing for a guest of this property only.
 */
export function LinkedPropertiesCard({ properties }: { properties: string[] }) {
    if (properties.length === 0) {
        return null;
    }

    return (
        <HoverCard>
            <HoverCardTrigger
                delay={150}
                render={
                    <span
                        role="img"
                        aria-label={`Also a guest at ${joinNames(properties)}`}
                        className="inline-flex"
                    />
                }
            >
                <Link2 aria-hidden className="size-4 text-muted-foreground" />
            </HoverCardTrigger>
            <HoverCardContent align="start" className="flex flex-col gap-2">
                <p className="font-medium">Also a guest at</p>
                <ul className="flex max-h-64 flex-col gap-1 overflow-y-auto">
                    {properties.map((property) => (
                        <li key={property} className="flex items-center gap-2">
                            <Building2
                                aria-hidden
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                            <span className="min-w-0">{property}</span>
                        </li>
                    ))}
                </ul>
            </HoverCardContent>
        </HoverCard>
    );
}
