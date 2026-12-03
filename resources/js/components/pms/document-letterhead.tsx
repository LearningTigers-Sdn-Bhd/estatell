import type { ReactNode } from 'react';
import { documentStyles } from '@/components/pms/print-styles';

/**
 * A browser drawing of `pdf/partials/letterhead.blade.php`. The document heading sits on the right. Only a
 * look with a logo URL shows the logo. Change both files together.
 */
export function DocumentLetterhead({
    look,
    propertyName,
    children,
}: {
    look: App.Data.Property.PrintLookData;
    propertyName: string;
    children: ReactNode;
}) {
    const styles = documentStyles(look);

    return (
        <header className="flex items-start gap-3 border-b border-b-foreground pb-3">
            {look.logoUrl && (
                // The PDF box is 72 by 48 pt.
                <img
                    src={look.logoUrl}
                    alt=""
                    className="max-h-15 max-w-22 shrink-0 object-contain"
                />
            )}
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
            <div className="w-2/5 shrink-0 text-right">{children}</div>
        </header>
    );
}
