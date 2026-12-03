import { LetterBookingDetails } from '@/components/pms/letter-booking-details';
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
    const bookingDetails =
        bookingRows.length > 0 ? (
            <LetterBookingDetails heading={bookingHeading} rows={bookingRows} />
        ) : null;

    return (
        <div className="flex flex-col gap-4 rounded-xl border bg-card p-4 text-sm">
            <div className="flex items-start justify-between gap-4 border-b pb-3">
                <span className="font-semibold">{propertyName}</span>
                <div className="flex flex-col items-end gap-0.5 text-right">
                    <span className="font-semibold">{title}</span>
                    <span className="tabular-nums">{reference}</span>
                    <span className="text-muted-foreground tabular-nums">
                        {date}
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
                bookingDetails={bookingDetails}
            />
            {!hasBookingDetails(body) && bookingDetails}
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
