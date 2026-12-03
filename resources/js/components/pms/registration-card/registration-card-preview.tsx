import type { ReactNode } from 'react';
import { documentStyles } from '@/components/pms/print-styles';
import { RegistrationCardHeader } from '@/components/pms/registration-card/registration-card-header';
import { cn } from '@/lib/utils';

export type CardLine = { field: string; label: string; value: string };

type Props = {
    /** The Print design. */
    look: App.Data.Property.PrintLookData;
    header: App.Enums.RegistrationCardHeader;
    propertyName: string;
    number?: string | null;
    guest: CardLine[];
    stay: CardLine[];
    prices: CardLine[];
    /** The offers tick box. Null leaves the line out. */
    offers: boolean | null;
    /** The remarks box before the signature. Null leaves it out. */
    remarks?: CardLine | null;
    terms: ReactNode;
    /** The name under the signature line of a signed card. */
    signer?: string | null;
    /** Translates a label to the language of the card. */
    word?: (text: string) => string;
};

type Styles = ReturnType<typeof documentStyles>;

function Line({
    label,
    value,
    styles,
}: {
    label: string;
    value: string;
    styles: Styles;
}) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-muted-foreground" style={styles.label}>
                {label}
            </dt>
            <dd className="font-bold">{value}</dd>
        </div>
    );
}

function Section({
    title,
    styles,
    first = false,
    className,
    children,
}: {
    title: string;
    styles: Styles;
    /** The line under the header is above the first section. */
    first?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            className={cn('flex flex-col gap-2', !first && 'border-t pt-3')}
        >
            <h4
                className="tracking-wide text-muted-foreground uppercase"
                style={styles.overline}
            >
                {title}
            </h4>
            <dl className={cn('grid grid-cols-2 gap-x-3 gap-y-2', className)}>
                {children}
            </dl>
        </section>
    );
}

function Lines({ lines, styles }: { lines: CardLine[]; styles: Styles }) {
    return lines.map((line) => (
        <Line
            key={line.field}
            label={line.label}
            value={line.value}
            styles={styles}
        />
    ));
}

/**
 * The registration card as it prints. Settings fills it with sample data, the staff sheet with the guest's card.
 */
export function RegistrationCardPreview({
    look,
    header,
    number = null,
    propertyName,
    guest,
    stay,
    prices,
    offers,
    remarks = null,
    terms,
    signer = null,
    word = (text) => text,
}: Props) {
    const styles = documentStyles(look);

    return (
        <div
            className="flex flex-col gap-3 rounded-xl border bg-card p-4 text-card-foreground"
            style={styles.body}
        >
            <RegistrationCardHeader
                look={look}
                header={header}
                propertyName={propertyName}
                number={number}
                title={word('Registration card')}
            />

            <Section first styles={styles} title={word('Guest details')}>
                <Lines styles={styles} lines={guest} />
            </Section>

            {stay.length > 0 && (
                <Section styles={styles} title={word('Stay details')}>
                    <Lines styles={styles} lines={stay} />
                </Section>
            )}

            {prices.length > 0 && (
                <Section
                    styles={styles}
                    title={word('Estimated charges at booking')}
                >
                    <Lines styles={styles} lines={prices} />
                </Section>
            )}

            {offers !== null && (
                <p className="flex items-center gap-2 border-t pt-3">
                    <span
                        aria-hidden
                        className="flex size-3.5 shrink-0 items-center justify-center rounded-sm border"
                    >
                        {offers ? '✓' : ''}
                    </span>
                    <span>
                        {word('I agree to receive offers from :name.').replace(
                            ':name',
                            propertyName,
                        )}
                    </span>
                </p>
            )}

            <div className="border-t pt-3">{terms}</div>

            {remarks && (
                <div className="flex flex-col gap-0.5 border-t pt-3">
                    <span
                        className="tracking-wide text-muted-foreground uppercase"
                        style={styles.overline}
                    >
                        {remarks.label}
                    </span>
                    <span className="min-h-8 font-bold whitespace-pre-line">
                        {remarks.value}
                    </span>
                </div>
            )}

            <div className="mt-2 flex flex-col gap-1">
                <span className="h-8 border-b" aria-hidden />
                <span className="text-muted-foreground" style={styles.label}>
                    {signer ?? word('Guest signature')}
                </span>
            </div>

            <footer
                className="mt-2 flex flex-col gap-1 text-muted-foreground"
                style={styles.small}
            >
                {look.footerText && (
                    <p className="text-center whitespace-pre-line">
                        {look.footerText}
                    </p>
                )}
                <p>{[propertyName, number].filter(Boolean).join(' · ')}</p>
            </footer>
        </div>
    );
}
