import { Car, Footprints, Ruler } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

const icons = {
    walk: Footprints,
    road: Car,
    straight_line: Ruler,
};

/** How far a nearby place is, with an icon for a walk, a drive or a straight line on the map. */
export function DistanceBadge({
    kind,
    label,
    variant = 'outline',
}: {
    kind: App.Enums.PlaceDistanceKind;
    label: string;
    variant?: 'outline' | 'secondary';
}) {
    const Icon = icons[kind];

    return (
        <Badge variant={variant}>
            <Icon data-icon="inline-start" aria-hidden />
            {label}
        </Badge>
    );
}
