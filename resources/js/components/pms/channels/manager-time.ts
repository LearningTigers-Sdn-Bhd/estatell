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
