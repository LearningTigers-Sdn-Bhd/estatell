import { DocumentLetterhead } from '@/components/pms/document-letterhead';
import { LetterBookingDetails } from '@/components/pms/letter-booking-details';
import { documentStyles } from '@/components/pms/print-styles';
import {
    TermsPreview,
    hasBookingDetails,
} from '@/components/pms/terms-preview';

type Props = {
    /** The Print configuration. */
    look: App.Data.Property.PrintLookData;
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
 * A browser drawing of `pdf/confirmation-letter.blade.php`, so it follows every change. The preview sheet fills it
 * with a booking. It copies the look of `ConfirmationLetterSample` in Settings: change all three together.
 */
export function ConfirmationLetterPreview({
    look,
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
    const styles = documentStyles(look);
    const bookingDetails =
        bookingRows.length > 0 ? (
            <LetterBookingDetails
                heading={bookingHeading}
                rows={bookingRows}
                styles={styles}
            />
        ) : null;

    return (
        <div
            className="flex flex-col gap-4 rounded-xl border bg-card p-4 text-card-foreground"
            style={styles.body}
        >
            <DocumentLetterhead look={look} propertyName={propertyName}>
                <p className="pb-1 font-bold" style={styles.title}>
                    {title}
                </p>
                <p className="tabular-nums">{reference}</p>
                <p
                    className="text-muted-foreground tabular-nums"
                    style={styles.small}
                >
                    {date}
                </p>
            </DocumentLetterhead>
            {recipient.length > 0 && (
                <div>
                    {recipient.map((line, index) => (
                        <p
                            key={index}
                            style={index === 0 ? undefined : styles.small}
                        >
                            {line}
                        </p>
                    ))}
                </div>
            )}
            <TermsPreview
                body={body}
                values={placeholderValues}
                bookingDetails={bookingDetails}
                styles={{ text: styles.body, heading: styles.heading }}
            />
            {!hasBookingDetails(body) && bookingDetails}
            {footer.map((block, index) => (
                <div
                    key={block.heading}
                    className={index === 0 ? 'mt-2' : undefined}
                >
                    <p className="font-bold" style={styles.heading}>
                        {block.heading}
                    </p>
                    {block.lines.map((line, lineIndex) => (
                        <p
                            key={lineIndex}
                            className="whitespace-pre-line"
                            style={styles.small}
                        >
                            {line}
                        </p>
                    ))}
                </div>
            ))}
            {look.footerText && (
                <p
                    className="mt-2 text-center text-muted-foreground"
                    style={styles.small}
                >
                    {look.footerText}
                </p>
            )}
        </div>
    );
}
