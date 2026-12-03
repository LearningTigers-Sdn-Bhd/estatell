import type { ReactNode } from 'react';
import { documentStyles } from '@/components/pms/print-styles';
import type { FontStyleOption } from '@/components/pms/settings/print-general-form';

type Settings = App.Data.Property.PrintSettingsData;
type Profile = App.Data.Property.PropertyProfileData;
type Tax = App.Data.Property.PrintTaxData;

/** The fonts and the text sizes of the PDF as inline styles: they come from the settings, so no class can hold them. */
export function printStyles(
    settings: Pick<Settings, 'font' | 'fontSize'>,
    fonts: FontStyleOption[],
) {
    const font = fonts.find((option) => option.value === settings.font);

    return documentStyles({
        fontSize: settings.fontSize,
        headingFamily: font?.headingFamily,
        bodyFamily: font?.bodyFamily,
    });
}

/** The address lines as the PDF prints them: line 1, line 2, postcode and city, country. */
export function addressLines(profile: Profile): string[] {
    return [
        profile.addressLine1,
        profile.addressLine2,
        [profile.postalCode, profile.city].filter(Boolean).join(' '),
        profile.countryName,
    ].filter((line): line is string => !!line);
}

/** Phone and email on one line, as the PDF prints them. */
export function contactLine(profile: Profile): string | null {
    return (
        [profile.contactPhone, profile.contactEmail]
            .filter(Boolean)
            .join(' · ') || null
    );
}

/** The registration number, the TIN, the printed licences and the picked tax numbers, as the PDF prints them. */
export function registrationLines(
    settings: Settings,
    profile: Profile,
    taxes: Tax[],
): string[] {
    return [
        settings.showRegistrationNumber && profile.registrationNumber
            ? `Registration no. ${profile.registrationNumber}`
            : null,
        settings.showTin && profile.tin ? `TIN ${profile.tin}` : null,
        ...profile.printedLicences,
        ...taxes
            .filter(
                (tax) =>
                    settings.taxIds.includes(tax.id) && tax.registrationNumber,
            )
            .map((tax) => `${tax.code} ${tax.registrationNumber}`),
    ].filter((line): line is string => !!line);
}

/** A browser drawing of `pdf/partials/letterhead.blade.php`. The document heading sits on the right. The logo is left out. */
export function PrintLetterhead({
    settings,
    profile,
    taxes,
    fonts,
    children,
}: {
    settings: Settings;
    profile: Profile;
    taxes: Tax[];
    fonts: FontStyleOption[];
    children: ReactNode;
}) {
    const styles = printStyles(settings, fonts);
    const contact = contactLine(profile);

    return (
        <div className="flex items-start gap-3 border-b border-b-foreground pb-3">
            <div
                className="min-w-0 flex-1 wrap-break-word"
                style={styles.small}
            >
                <p className="pb-1 font-bold" style={styles.heading}>
                    {profile.name}
                </p>
                {profile.legalName && profile.legalName !== profile.name && (
                    <p>{profile.legalName}</p>
                )}
                {settings.showAddress &&
                    addressLines(profile).map((line) => (
                        <p key={line}>{line}</p>
                    ))}
                {settings.showContact && contact && <p>{contact}</p>}
                {registrationLines(settings, profile, taxes).map((line) => (
                    <p key={line} className="text-muted-foreground">
                        {line}
                    </p>
                ))}
            </div>
            <div className="w-2/5 shrink-0 text-right">{children}</div>
        </div>
    );
}
