import { DocumentLetterhead } from '@/components/pms/document-letterhead';
import { documentStyles } from '@/components/pms/print-styles';

/**
 * A browser drawing of the header of `pdf/registration-card.blade.php`. Only a look with a logo URL shows the logo. Change both
 * together.
 */
export function RegistrationCardHeader({
    look,
    header,
    propertyName,
    number,
    title,
}: {
    look: App.Data.Property.PrintLookData;
    header: App.Enums.RegistrationCardHeader;
    propertyName: string;
    number: string | null;
    title: string;
}) {
    const styles = documentStyles(look);

    if (header === 'compact') {
        return (
            <header className="flex items-center justify-between gap-3 border-b border-b-foreground pb-2">
                <div className="flex min-w-0 items-center gap-3">
                    {look.logoUrl && (
                        // The PDF box is 48 by 24 pt.
                        <img
                            src={look.logoUrl}
                            alt=""
                            className="max-h-7.5 max-w-15 shrink-0 object-contain"
                        />
                    )}
                    <p
                        className="min-w-0 font-bold wrap-break-word"
                        style={styles.heading}
                    >
                        {propertyName}
                    </p>
                </div>
                <p className="w-2/5 shrink-0 text-right">
                    {[title, number].filter(Boolean).join(' · ')}
                </p>
            </header>
        );
    }

    return (
        <DocumentLetterhead look={look} propertyName={propertyName}>
            <p className="pb-1 font-bold" style={styles.title}>
                {title}
            </p>
            {number && <p className="tabular-nums">{number}</p>}
        </DocumentLetterhead>
    );
}
