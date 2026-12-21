const formatter = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

/** A timestamp as "11 Dec, 09:12". */
export function shortTime(at: string | null): string {
    return at === null ? '—' : formatter.format(new Date(at));
}

const withYear = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

/** A timestamp with its year and a 12-hour time, as "14 Oct 2026, 8:00 pm". */
export function fullTime(at: string): string {
    return withYear.format(new Date(at));
}

const relative = new Intl.RelativeTimeFormat('en-GB', { numeric: 'auto' });
const STEPS: [Intl.RelativeTimeFormatUnit, number][] = [
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
];

/** A past moment as "5 minutes ago", "3 hours ago" or "2 days ago". */
export function timeAgo(at: string): string {
    const seconds = Math.round((Date.now() - Date.parse(at)) / 1000);

    for (const [unit, size] of STEPS) {
        if (seconds >= size) {
            return relative.format(-Math.floor(seconds / size), unit);
        }
    }

    return 'just now';
}
