import { cn } from '@/lib/utils';

type Mark = { letter: string; background: string; color: string };

/**
 * Each OTA's mark, keyed by its name in lower case without spaces or dots. `file` is a logo in `public/images/ota/`;
 * without one the OTA shows its letter on its brand colour.
 */
const MARKS: Record<string, Mark & { file?: string }> = {
    bookingcom: { letter: 'B.', background: '#003580', color: '#ffffff' },
    agoda: { letter: 'a', background: '#2067da', color: '#ffffff' },
    tripcom: { letter: 'T', background: '#287dfa', color: '#ffffff' },
    ctrip: { letter: 'T', background: '#287dfa', color: '#ffffff' },
    tiketcom: { letter: 't', background: '#0064d2', color: '#fdd835' },
    expedia: { letter: 'E', background: '#fddb32', color: '#191e3b' },
    traveloka: { letter: 'T', background: '#1ba0e2', color: '#ffffff' },
    hostelworld: { letter: 'H', background: '#f25622', color: '#ffffff' },
    airbnb: { letter: 'A', background: '#ff5a5f', color: '#ffffff' },
};

function key(name: string): string {
    return name.toLowerCase().replace(/[^a-z0-9]/g, '');
}

/**
 * The OTA's logo, a small square in front of its name. An OTA without a mark gets its first letter in grey. The
 * name is for a screen reader only when `decorative` is false, since a name usually follows the logo.
 */
export function OtaLogo({
    name,
    className,
    decorative = true,
}: {
    name: string;
    className?: string;
    decorative?: boolean;
}) {
    const mark = MARKS[key(name)];
    const box = cn(
        'inline-flex size-5 shrink-0 items-center justify-center overflow-hidden rounded text-[0.625rem] leading-none font-bold',
        !mark && 'bg-muted text-muted-foreground',
        className,
    );
    const label = decorative
        ? { 'aria-hidden': true }
        : { role: 'img', 'aria-label': name };

    if (mark?.file) {
        return (
            <img
                src={`/images/ota/${mark.file}`}
                alt={decorative ? '' : name}
                className={cn(box, 'bg-white object-contain')}
            />
        );
    }

    return (
        <span
            {...label}
            className={box}
            style={
                mark
                    ? { backgroundColor: mark.background, color: mark.color }
                    : undefined
            }
        >
            {mark?.letter ?? (name.trim().charAt(0).toUpperCase() || '?')}
        </span>
    );
}

/** The logo and the name together, as a table cell or a list line shows an OTA. */
export function OtaName({
    name,
    className,
}: {
    name: string;
    className?: string;
}) {
    return (
        <span
            className={cn('inline-flex min-w-0 items-center gap-2', className)}
        >
            <OtaLogo name={name} />
            <span className="truncate">{name}</span>
        </span>
    );
}
