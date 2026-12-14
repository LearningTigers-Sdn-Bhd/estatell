/**
 * A date (`2026-09-12`) as "12 Sep 2026", or a date and time (`2026-09-12 14:30`) as "12 Sep 2026, 14:30", for places
 * that need text, such as a select label. Parsed as a local date so it never shifts a day; the time is shown as sent.
 */
export function formatDate(date: string): string {
    const [day, time] = date.split(' ');
    const [year, month, dayOfMonth] = day.split('-').map(Number);
    const text = new Date(year, month - 1, dayOfMonth).toLocaleDateString(
        'en-GB',
        {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        },
    );

    return time ? `${text}, ${time.slice(0, 5)}` : text;
}

/**
 * A date (`2026-09-12`) shown as "12 Sep 2026", or a date and time (`2026-09-12 14:30`) as "12 Sep 2026, 14:30".
 * Parsed as a local date so it never shifts a day.
 */
export function DateText({ date }: { date: string | null }) {
    if (!date) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <time dateTime={date.replace(' ', 'T')} className="tabular-nums">
            {formatDate(date)}
        </time>
    );
}
