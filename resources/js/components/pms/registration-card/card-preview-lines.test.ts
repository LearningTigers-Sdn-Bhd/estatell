import { expect, test } from 'vite-plus/test';
import { cardPreviewLines } from './card-preview-lines';

const field = (name: string, group: string, label: string) => ({
    field: name,
    group,
    label,
    visibility: 'optional',
    value: null,
});

const card = {
    fields: [
        field('full_name', 'guest', 'Full name'),
        field('identity_document', 'guest', 'ID document'),
        field('vehicle_plate', 'guest', 'Vehicle plate'),
        field('remarks', 'guest', 'Remarks'),
        field('marketing_consent', 'guest', 'Offers'),
        field('room', 'stay', 'Room'),
    ],
    draftFields: [
        {
            field: 'full_name',
            group: 'guest',
            label: 'Full name',
            value: 'Aisyah',
        },
        {
            field: 'vehicle_plate',
            group: 'guest',
            label: 'Vehicle plate',
            value: 'OLD 1',
        },
        { field: 'room', group: 'stay', label: 'Room', value: 'Deluxe · 204' },
    ],
    signedFields: null,
    documents: [{ id: 7, label: 'MyKad •••• 1234' }],
    labels: { 'Full name': 'Nama penuh' },
};

const draft = {
    documentId: '7',
    vehiclePlate: 'WXY 1234',
    remarks: 'Late',
    showPrices: null,
};

test('a draft shows every visible field with what staff typed', () => {
    const lines = cardPreviewLines(card, draft, null);

    expect(lines.guest).toEqual([
        { field: 'full_name', label: 'Nama penuh', value: 'Aisyah' },
        {
            field: 'identity_document',
            label: 'ID document',
            value: 'MyKad •••• 1234',
        },
        { field: 'vehicle_plate', label: 'Vehicle plate', value: 'WXY 1234' },
    ]);
    expect(lines.stay[0].value).toBe('Deluxe · 204');
    expect(lines.remarks?.value).toBe('Late');
    expect(lines.offers).toBe(false);
});

test('a signed card ignores the draft and the live fields', () => {
    const lines = cardPreviewLines(
        {
            ...card,
            signedFields: [
                {
                    field: 'vehicle_plate',
                    group: 'guest',
                    label: 'Vehicle plate',
                    value: 'SIGNED 1',
                },
            ],
        },
        draft,
        null,
    );

    expect(lines.guest).toEqual([
        { field: 'vehicle_plate', label: 'Vehicle plate', value: 'SIGNED 1' },
    ]);
    expect(lines.remarks).toBeNull();
    expect(lines.offers).toBeNull();
});

test.each([
    { choice: null, sourceShows: true, shown: true },
    { choice: null, sourceShows: false, shown: false },
    { choice: true, sourceShows: false, shown: true },
    { choice: false, sourceShows: true, shown: false },
])(
    'prices on a draft: choice $choice, source $sourceShows',
    ({ choice, sourceShows, shown }) => {
        const line = {
            field: 'total_charges',
            label: 'Total charges',
            value: 'MYR 300.00',
        };

        const lines = cardPreviewLines(
            card,
            { ...draft, showPrices: choice },
            { choice: null, sourceShows, lines: [line] },
        );

        expect(lines.prices).toEqual(shown ? [line] : []);
    },
);
