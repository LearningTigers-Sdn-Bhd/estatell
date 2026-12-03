import { expect, test } from 'vite-plus/test';
import { shownLetterBlocks } from './confirmation-letter-blocks';

const sheet = {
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

const blocks = (edit: { showPrices: boolean; showPaymentDetails: boolean }) => {
    const shown = shownLetterBlocks(sheet, edit);

    return [...shown.bookingRows, ...shown.footer].map((row) => row.block);
};

test('both switches on show every block', () => {
    expect(blocks({ showPrices: true, showPaymentDetails: true })).toEqual([
        'stay_dates',
        'total_price',
        'cancellation_policy',
        'payment_details',
    ]);
});

test('each switch hides only its own blocks', () => {
    expect(blocks({ showPrices: false, showPaymentDetails: true })).toEqual([
        'stay_dates',
        'cancellation_policy',
        'payment_details',
    ]);
    expect(blocks({ showPrices: true, showPaymentDetails: false })).toEqual([
        'stay_dates',
        'total_price',
        'cancellation_policy',
    ]);
});
