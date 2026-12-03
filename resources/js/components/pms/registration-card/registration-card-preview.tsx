import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type CardLine = { field: string; label: string; value: string };

type Props = {
    propertyName: string;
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

function Line({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{value}</dd>
        </div>
    );
}

function Section({
    title,
    className,
    children,
}: {
    title: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-2 border-t pt-3">
            <h4 className="text-[0.65rem] font-medium tracking-wide text-muted-foreground uppercase">
                {title}
            </h4>
            <dl className={cn('grid grid-cols-2 gap-x-3 gap-y-2', className)}>
                {children}
            </dl>
        </section>
    );
}

function Lines({ lines }: { lines: CardLine[] }) {
    return lines.map((line) => (
        <Line key={line.field} label={line.label} value={line.value} />
    ));
}

/**
 * The registration card as it prints. Settings fills it with sample data, the staff sheet with the guest's card.
 */
export function RegistrationCardPreview({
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
    return (
        <div className="flex flex-col gap-3 rounded-xl border bg-card p-4 text-xs text-card-foreground">
            <header className="flex flex-col gap-0.5">
                <p className="text-sm font-medium">{propertyName}</p>
                <p className="text-muted-foreground">
                    {word('Registration card')}
                </p>
            </header>

            <Section title={word('Guest details')}>
                <Lines lines={guest} />
            </Section>

            {stay.length > 0 && (
                <Section title={word('Stay details')}>
                    <Lines lines={stay} />
                </Section>
            )}

            {prices.length > 0 && (
                <Section title={word('Estimated charges at booking')}>
                    <Lines lines={prices} />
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
                    <span className="text-muted-foreground">
                        {remarks.label}
                    </span>
                    <span className="min-h-8 font-medium whitespace-pre-line">
                        {remarks.value}
                    </span>
                </div>
            )}

            <div className="mt-2 flex flex-col gap-1">
                <span className="h-8 border-b" aria-hidden />
                <span className="text-muted-foreground">
                    {signer ?? word('Guest signature')}
                </span>
            </div>
        </div>
    );
}
