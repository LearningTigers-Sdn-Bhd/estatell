import { documentStyles } from '@/components/pms/print-styles';

type Look = App.Data.Registration.RegistrationCardLookData;

/** A browser drawing of the header of `pdf/registration-card.blade.php`, without the logo. Change both together. */
export function RegistrationCardHeader({
    look,
    propertyName,
    number,
    title,
}: {
    look: Look;
    propertyName: string;
    number: string | null;
    title: string;
}) {
    const styles = documentStyles(look);

    if (look.header === 'compact') {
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
        <header className="flex items-start gap-3 border-b border-b-foreground pb-3">
            <div
                className="min-w-0 flex-1 wrap-break-word"
                style={styles.small}
            >
                <p className="pb-1 font-bold" style={styles.heading}>
                    {propertyName}
                </p>
                {look.legalName && <p>{look.legalName}</p>}
                {[...look.addressLines, ...look.contactLines].map((line) => (
                    <p key={line}>{line}</p>
                ))}
                {look.registrationLines.map((line) => (
                    <p key={line} className="text-muted-foreground">
                        {line}
                    </p>
                ))}
            </div>
            <div className="w-2/5 shrink-0 text-right">
                <p className="pb-1 font-bold" style={styles.title}>
                    {title}
                </p>
                {number && <p className="tabular-nums">{number}</p>}
            </div>
        </header>
    );
}
