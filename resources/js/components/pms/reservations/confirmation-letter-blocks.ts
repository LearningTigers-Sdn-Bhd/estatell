type Sheet = App.Data.Reservations.ConfirmationLetterSheetData;

export type LetterEdit = {
    body: string;
    showRecipient: boolean;
    showPrices: boolean;
    showCancellationPolicy: boolean;
    showPaymentDetails: boolean;
};

/** The recipient, booking rows and footer blocks the letter prints while the switches are as given. */
export function shownLetterBlocks(
    sheet: Pick<Sheet, 'recipient' | 'bookingRows' | 'footer' | 'priceBlocks'>,
    edit: Omit<LetterEdit, 'body'>,
): Pick<Sheet, 'recipient' | 'bookingRows' | 'footer'> {
    const footerSwitches: Partial<
        Record<App.Enums.ConfirmationLetterBlock, boolean>
    > = {
        cancellation_policy: edit.showCancellationPolicy,
        payment_details: edit.showPaymentDetails,
    };

    return {
        recipient: edit.showRecipient ? sheet.recipient : [],
        bookingRows: sheet.bookingRows.filter(
            (row) => edit.showPrices || !sheet.priceBlocks.includes(row.block),
        ),
        footer: sheet.footer.filter(
            (block) =>
                footerSwitches[
                    block.block as App.Enums.ConfirmationLetterBlock
                ] ?? true,
        ),
    };
}
