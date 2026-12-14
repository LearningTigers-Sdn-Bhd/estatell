import type { ReactNode } from 'react';

export function Container({
    children,
    className = '',
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={`mx-auto w-full max-w-6xl px-5 sm:px-8 ${className}`}>
            {children}
        </div>
    );
}

/**
 * A photo behind a dark header, with the landing hero's overlays so white text stays readable: a dark wash, a
 * left-to-right gradient behind the text and a fade at the bottom. Put it first inside a `dark relative isolate
 * overflow-hidden` header.
 */
export function HeaderPhoto({ src }: { src: string }) {
    return (
        <div aria-hidden="true" className="absolute inset-0 -z-10">
            <img
                src={src}
                alt=""
                className="absolute inset-0 size-full object-cover"
            />
            <div className="absolute inset-0 bg-background/45" />
            <div className="absolute inset-0 bg-gradient-to-r from-background/95 via-background/70 to-background/25" />
            <div className="absolute inset-0 bg-gradient-to-t from-background/60 via-transparent to-transparent" />
        </div>
    );
}

/** A blog date (`2026-11-30`) as "30 Nov 2026". Read as UTC, so it never shifts a day. */
export function formatPostDate(day: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone: 'UTC',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${day}T00:00:00Z`));
}
