import { expect, test } from 'vite-plus/test';
import { shownLetterBlocks } from './confirmation-letter-blocks';

const sheet = {
    recipient: ['Tan Wei Ming'],
    bookingRows: [
        { block: 'stay_dates', label: 'Arrival', lines: ['Sat 12 Oct 2026'] },
        { block: 'total_price', label: 'Total', lines: ['MYR 2,004.00'] },
    ],
    footer: [
        { block: 'cancellation_policy', heading: 'Policy', lines: ['Free'] },
        { block: 'payment_details', heading: 'Payment', lines: ['Maybank'] },
    ],
    priceBlocks: ['total_price', 'deposit_paid', 'balance_due'],
};

const allOn = {
    showRecipient: true,
    showPrices: true,
    showCancellationPolicy: true,
    showPaymentDetails: true,
};

const blocks = (off: Partial<typeof allOn> = {}) => {
    const shown = shownLetterBlocks(sheet, { ...allOn, ...off });

    return [
        ...shown.recipient,
        ...[...shown.bookingRows, ...shown.footer].map((row) => row.block),
    ];
};

const every = [
    'Tan Wei Ming',
    'stay_dates',
    'total_price',
    'cancellation_policy',
    'payment_details',
];

test('all switches on show every block', () => {
    expect(blocks()).toEqual(every);
});

test.each([
    ['showRecipient', 'Tan Wei Ming'],
    ['showPrices', 'total_price'],
    ['showCancellationPolicy', 'cancellation_policy'],
    ['showPaymentDetails', 'payment_details'],
])('%s hides only its own blocks', (name, hidden) => {
    expect(blocks({ [name]: false })).toEqual(
        every.filter((block) => block !== hidden),
    );
});
