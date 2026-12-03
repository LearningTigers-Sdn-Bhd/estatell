import type { ReactNode } from 'react';
import { DocumentLetterhead } from '@/components/pms/document-letterhead';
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

/** The letterhead drawn from the form state of a settings page. */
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
    const font = fonts.find((option) => option.value === settings.font);
    const contact = contactLine(profile);

    return (
        <DocumentLetterhead
            propertyName={profile.name}
            look={{
                headingFamily: font?.headingFamily ?? '',
                bodyFamily: font?.bodyFamily ?? '',
                fontSize: settings.fontSize,
                legalName:
                    profile.legalName !== profile.name
                        ? profile.legalName
                        : null,
                addressLines: settings.showAddress ? addressLines(profile) : [],
                contactLines: settings.showContact && contact ? [contact] : [],
                registrationLines: registrationLines(settings, profile, taxes),
                footerText: settings.footerText,
            }}
        >
            {children}
        </DocumentLetterhead>
    );
}
