import { DocumentLetterhead } from '@/components/pms/document-letterhead';
import { documentStyles } from '@/components/pms/print-styles';

/** A browser drawing of the header of `pdf/registration-card.blade.php`, without the logo. Change both together. */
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
                <p
                    className="min-w-0 font-bold wrap-break-word"
                    style={styles.heading}
                >
                    {propertyName}
                </p>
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
