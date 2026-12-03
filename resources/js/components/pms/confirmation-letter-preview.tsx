import {
    TermsPreview,
    hasBookingDetails,
} from '@/components/pms/terms-preview';

type Props = {
    title: string;
    reference: string;
    date: string;
    propertyName: string;
    recipient: string[];
    /** The raw text with placeholders. */
    body: string;
    placeholderValues: Record<string, string>;
    bookingHeading: string;
    bookingRows: { label: string; lines: string[] }[];
    footer: { heading: string; lines: string[] }[];
};

/**
 * The confirmation letter as it prints, drawn in the browser so it follows every change. Used with sample data in
 * Settings and with the booking's own data in its preview sheet.
 */
export function ConfirmationLetterPreview({
    title,
    reference,
    date,
    propertyName,
    recipient,
    body,
    placeholderValues,
    bookingHeading,
    bookingRows,
    footer,
}: Props) {
    const bookingBox =
        bookingRows.length > 0 ? (
            <section
                aria-label={bookingHeading}
                className="flex flex-col gap-2 rounded-lg border bg-muted/40 p-3 text-sm"
            >
                <h5 className="font-semibold">{bookingHeading}</h5>
                <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                    {bookingRows.map((row) => (
                        <div key={row.label} className="contents">
                            <dt className="text-muted-foreground">
                                {row.label}
                            </dt>
                            <dd className="flex flex-col">
                                {row.lines.map((line, index) => (
                                    <span key={index}>{line}</span>
                                ))}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>
        ) : null;

    return (
        <div className="flex flex-col gap-4 rounded-xl border bg-card p-4 text-sm">
            <div className="flex items-start justify-between gap-4 border-b pb-3">
                <span className="font-semibold">{propertyName}</span>
                <div className="flex flex-col items-end gap-0.5 text-right">
                    <span className="font-semibold">{title}</span>
                    <span className="text-muted-foreground tabular-nums">
                        {reference} · {date}
                    </span>
                </div>
            </div>
            {recipient.length > 0 && (
                <div className="flex flex-col">
                    {recipient.map((line, index) => (
                        <span
                            key={index}
                            className={
                                index === 0
                                    ? 'font-medium'
                                    : 'text-muted-foreground'
                            }
                        >
                            {line}
                        </span>
                    ))}
                </div>
            )}
            <TermsPreview
                body={body}
                values={placeholderValues}
                bookingDetails={bookingBox}
            />
            {!hasBookingDetails(body) && bookingBox}
            {footer.map((block) => (
                <div
                    key={block.heading}
                    className="flex flex-col gap-0.5 border-t pt-3"
                >
                    <span className="font-medium">{block.heading}</span>
                    {block.lines.map((line, index) => (
                        <span
                            key={index}
                            className="whitespace-pre-line text-muted-foreground"
                        >
                            {line}
                        </span>
                    ))}
                </div>
            ))}
        </div>
    );
}
