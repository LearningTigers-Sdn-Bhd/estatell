import type { CardLine } from './registration-card-preview';

type Card = App.Data.Registration.RegistrationCardPageData;

export type CardDraft = {
    documentId: string;
    vehiclePlate: string;
    remarks: string;
};

export type CardPreviewLines = {
    guest: CardLine[];
    stay: CardLine[];
    prices: CardLine[];
    offers: boolean | null;
    remarks: CardLine | null;
};

/**
 * The lines of the card preview. A draft shows every visible field, with what staff typed in place of the saved
 * answer. A signed card shows only what it froze at signing.
 */
export function cardPreviewLines(
    card: Pick<
        Card,
        'fields' | 'draftFields' | 'signedFields' | 'documents' | 'labels'
    >,
    draft: CardDraft,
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
    const offers = lines.find((line) => line.field === 'marketing_consent');
    const remarks = lines.find((line) => line.field === 'remarks');

    return {
        guest: group('guest'),
        stay: group('stay'),
        prices: group('prices'),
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
