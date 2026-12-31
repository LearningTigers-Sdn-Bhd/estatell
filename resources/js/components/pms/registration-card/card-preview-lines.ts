import type { CardLine } from './registration-card-preview';

type Card = App.Data.Registration.RegistrationCardPageData;
type Prices = App.Data.Registration.RegistrationCardPricesData;

export type CardDraft = {
    documentId: string;
    vehiclePlate: string;
    remarks: string;
    /** Null until staff choose: the booking's source decides. */
    showPrices: boolean | null;
};

export type CardPreviewLines = {
    guest: CardLine[];
    stay: CardLine[];
    prices: CardLine[];
    offers: boolean | null;
    remarks: CardLine | null;
};

/** Whether the draft shows its prices, with the switch as staff see it now. */
export const showsPrices = (draft: CardDraft, prices: Prices) =>
    draft.showPrices ?? prices.sourceShows;

/**
 * The lines of the card preview. A draft shows every visible field, with what staff typed in place of the saved
 * answer, and with prices as the switch says. A signed card shows only what it froze at signing.
 */
export function cardPreviewLines(
    card: Pick<
        Card,
        'fields' | 'draftFields' | 'signedFields' | 'documents' | 'labels'
    >,
    draft: CardDraft,
    prices: Prices | null,
): CardPreviewLines {
    const word = (text: string) => card.labels[text] ?? text;
    const signed = card.signedFields;
    const answers = new Map(
        (card.draftFields ?? []).map((field) => [field.field, field.value]),
    );

    if (signed === null) {
        answers.set(
            'identity_document',
            card.documents.find(
                (document) => String(document.id) === draft.documentId,
            )?.label ?? '',
        );
        answers.set('vehicle_plate', draft.vehiclePlate);
        answers.set('remarks', draft.remarks);
    }

    const lines = (signed ?? card.fields).map((field) => ({
        field: field.field,
        group: field.group,
        label: word(field.label),
        value: (signed === null ? answers.get(field.field) : field.value) ?? '',
    }));
    const group = (name: string): CardLine[] =>
        lines
            .filter(
                (line) =>
                    line.group === name &&
                    line.field !== 'marketing_consent' &&
                    line.field !== 'remarks',
            )
            .map(({ field, label, value }) => ({ field, label, value }));
    const priceLines = (): CardLine[] => {
        if (signed !== null || prices === null) {
            return group('prices');
        }

        return showsPrices(draft, prices)
            ? prices.lines.map((line) => ({ ...line, label: word(line.label) }))
            : [];
    };
    const offers = lines.find((line) => line.field === 'marketing_consent');
    const remarks = lines.find((line) => line.field === 'remarks');

    return {
        guest: group('guest'),
        stay: group('stay'),
        prices: priceLines(),
        offers: offers === undefined ? null : offers.value !== '',
        remarks:
            remarks === undefined
                ? null
                : {
                      field: remarks.field,
                      label: remarks.label,
                      value: remarks.value,
                  },
    };
}
