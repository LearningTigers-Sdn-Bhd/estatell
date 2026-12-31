import { router } from '@inertiajs/react';
import { Globe, PenLine } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import {
    ContactSection,
    IdentitySection,
    PersonalSection,
    PreferencesSection,
} from '@/components/pms/registration-card/guest-details-sections';
import { SignSection } from '@/components/pms/registration-card/sign-section';
import { StaySummary } from '@/components/pms/registration-card/stay-summary';
import { TermsSection } from '@/components/pms/registration-card/terms-section';
import {
    seenPrices,
    useCardForm,
} from '@/components/pms/registration-card/use-card-form';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { guest, sign } from '@/routes/registration';

type Card = App.Data.Registration.RegistrationCardPageData;

type Options = {
    genders: EnumOption[];
    identityTypes: EnumOption[];
    countries: EnumOption[];
};

/**
 * The guest screen's card, in section cards: the stay, the guest's details by the Layout tab,
 * the terms with their tick boxes in place, and the signature.
 * Typed values stay when the language changes, but the ticks reset because the wording changes.
 */
export function RegistrationCardForm({
    card,
    genders,
    identityTypes,
    countries,
    children,
}: {
    card: Card;
    /** Shown at the end of the scrolling body, for example the staff link. */
    children?: ReactNode;
} & Options) {
    const word = (text: string) => card.labels[text] ?? text;
    const visibility = Object.fromEntries(
        card.fields.map((field) => [field.field, field.visibility]),
    );
    const has = (field: string) => field in visibility;
    const mark = (field: string | null, label: string) =>
        field !== null && visibility[field] === 'required'
            ? `${word(label)} *`
            : word(label);

    const form = useCardForm(card);

    // A new language has new wording, so earlier ticks no longer apply.
    useEffect(() => {
        form.setData((data) => ({ ...data, locale: card.locale, ticks: [] }));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [card.locale]);

    const body = useRef<HTMLDivElement | null>(null);
    const prices = JSON.stringify(seenPrices(card));

    // New prices need a new signature, and the guest sees them at the top. `SignSection` empties its pad too.
    useEffect(() => {
        form.setData('signature', '');
        body.current?.scrollTo({ top: 0 });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [prices]);

    const switchLanguage = (locale: string) =>
        router.get(
            guest.url({ unitGuest: card.unitGuestId }),
            { locale },
            {
                only: ['card', 'countries'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );

    const boxesLeft = card.checklist.filter(
        (item) => !form.data.ticks.includes(item.position),
    ).length;
    const missing = [
        boxesLeft > 0
            ? word(':count to confirm').replace(':count', String(boxesLeft))
            : null,
        form.data.signature === '' ? word('Signature needed') : null,
        form.data.signer_name.trim() === '' ? word('Name of signer') : null,
    ].filter((message) => message !== null);
    const ready = missing.length === 0;

    const section = { card, form, word, mark, has };
    const stayFields = card.fields
        .filter((field) => field.value !== null && field.group !== 'guest')
        .map((field) => ({ ...field, label: word(field.label) }));

    return (
        <form
            className="flex min-h-0 flex-1 flex-col"
            onSubmit={(event) => {
                event.preventDefault();
                form.transform((data) => ({
                    ...data,
                    seen_prices: seenPrices(card),
                }));
                form.post(sign.url({ unitGuest: card.unitGuestId }), {
                    preserveScroll: true,
                });
            }}
        >
            <div ref={body} className="flex-1 overflow-y-auto">
                <div className="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex flex-col gap-1">
                            <h1 className="font-heading text-xl font-semibold">
                                {word('Welcome, :name').replace(
                                    ':name',
                                    card.guestName,
                                )}
                            </h1>
                            {card.walkPosition !== null &&
                                card.walkTotal > 1 && (
                                    <p className="text-sm text-muted-foreground tabular-nums">
                                        {word('Guest :position of :total')
                                            .replace(
                                                ':position',
                                                String(card.walkPosition),
                                            )
                                            .replace(
                                                ':total',
                                                String(card.walkTotal),
                                            )}
                                    </p>
                                )}
                        </div>
                        <EnumSelect
                            aria-label={word('Language')}
                            className="w-56"
                            icon={
                                <Globe
                                    aria-hidden
                                    className="text-muted-foreground"
                                />
                            }
                            options={card.localeOptions}
                            value={card.locale}
                            onValueChange={switchLanguage}
                        />
                    </div>

                    <StaySummary
                        fields={stayFields}
                        title={word('Your stay')}
                        locale={card.locale}
                    />

                    <div className="grid gap-6 lg:grid-cols-2">
                        <div className="flex flex-col gap-6">
                            <PersonalSection
                                {...section}
                                genders={genders}
                                countries={countries}
                            />
                            <ContactSection
                                {...section}
                                countries={countries}
                            />
                            <IdentitySection
                                {...section}
                                identityTypes={identityTypes}
                                countries={countries}
                            />
                            <PreferencesSection {...section} />
                        </div>
                        <div className="flex flex-col gap-6">
                            <TermsSection {...section} />
                            <SignSection {...section} />
                        </div>
                    </div>
                    {children}
                </div>
            </div>

            <div className="shrink-0 border-t bg-muted">
                <div className="mx-auto flex h-16 w-full max-w-5xl items-center justify-between gap-3 px-4">
                    <p className="text-sm text-muted-foreground">
                        {missing.join(' · ')}
                    </p>
                    <Button
                        type="submit"
                        disabled={!ready || form.processing}
                        focusableWhenDisabled
                    >
                        {form.processing ? (
                            <Spinner data-icon="inline-start" />
                        ) : (
                            <PenLine data-icon="inline-start" />
                        )}
                        {word('Sign card')}
                    </Button>
                </div>
            </div>
        </form>
    );
}
