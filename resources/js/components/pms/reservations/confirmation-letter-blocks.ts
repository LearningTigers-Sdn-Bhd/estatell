type Sheet = App.Data.Reservations.ConfirmationLetterSheetData;

export type LetterEdit = {
    body: string;
    showPrices: boolean;
    showPaymentDetails: boolean;
};

const paymentDetails: App.Enums.ConfirmationLetterBlock = 'payment_details';

/** The booking rows and footer blocks the letter prints while the two switches are as given. */
export function shownLetterBlocks(
    sheet: Pick<Sheet, 'bookingRows' | 'footer' | 'priceBlocks'>,
    edit: Pick<LetterEdit, 'showPrices' | 'showPaymentDetails'>,
): Pick<Sheet, 'bookingRows' | 'footer'> {
    return {
        bookingRows: sheet.bookingRows.filter(
            (row) => edit.showPrices || !sheet.priceBlocks.includes(row.block),
        ),
        footer: sheet.footer.filter(
            (block) =>
                edit.showPaymentDetails || block.block !== paymentDetails,
        ),
    };
}
