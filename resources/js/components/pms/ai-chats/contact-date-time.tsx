/** A date and time as "2 Dec 2026, 14:05". */
export function ContactDateTime({ at }: { at: string }) {
    return (
        <time dateTime={at} className="tabular-nums">
            {new Date(at).toLocaleString('en-GB', {
                dateStyle: 'medium',
                timeStyle: 'short',
            })}
        </time>
    );
}
