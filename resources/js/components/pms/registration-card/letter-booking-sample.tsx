/**
 * The Your booking box of a confirmation letter, with sample details, for the letter editor preview. The printed
 * letter fills it from the booking and the Layout tab.
 */
export function LetterBookingSample({
    values,
}: {
    values: Record<string, string>;
}) {
    const rows = [
        ['Arrival', values.arrival_date],
        ['Departure', `${values.departure_date} · ${values.nights} nights`],
        ['Rooms', 'Deluxe King · 2 adults · Breakfast included'],
        ['Total', 'MYR 2,004.00'],
    ];

    return (
        <section
            aria-label="Your booking (sample)"
            className="flex flex-col gap-2 rounded-lg border bg-muted/40 p-3"
        >
            <h5 className="font-semibold">Your booking</h5>
            <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                {rows.map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
