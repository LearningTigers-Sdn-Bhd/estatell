type Props = {
    heading: string;
    rows: { label: string; lines: string[] }[];
    /** Names the section for screen readers when the heading is not enough. */
    label?: string;
};

/** The booking details inside a confirmation letter: plain "label : value" lines, as the PDF prints them. */
export function LetterBookingDetails({
    heading,
    rows,
    label = heading,
}: Props) {
    return (
        <section aria-label={label} className="flex flex-col gap-2 text-sm">
            <h5 className="font-semibold">{heading}</h5>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                {rows.map((row) => (
                    <div key={row.label} className="contents">
                        <dt className="flex justify-between gap-3">
                            {row.label}
                            <span aria-hidden="true">:</span>
                        </dt>
                        <dd className="flex min-w-0 flex-col">
                            {row.lines.map((line, index) => (
                                <span key={index}>{line}</span>
                            ))}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
