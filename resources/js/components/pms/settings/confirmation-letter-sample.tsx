import { ConfirmationLetterPreview } from '@/components/pms/confirmation-letter-preview';

type Block = App.Data.Property.ConfirmationLetterBlockData;
type BlockName = App.Enums.ConfirmationLetterBlock;

/**
 * A rough picture of the confirmation letter with sample booking details, drawn in the browser from the Layout
 * table, so it follows every click. The printed letter takes the text from the Letters tab.
 */
export function ConfirmationLetterSample({
    title,
    blocks,
    propertyName,
    bankAccounts,
    paymentNotes,
}: {
    title: string;
    /** In letter order. */
    blocks: Block[];
    propertyName: string;
    bankAccounts: string[];
    paymentNotes: string | null;
}) {
    const shows = (name: BlockName) =>
        blocks.some((block) => block.block === name && block.visible);
    const bookingRows = blocks.flatMap((block): [string, string][] => {
        if (block.section !== 'booking' || block.parent || !block.visible) {
            return [];
        }

        switch (block.block) {
            case 'stay_dates':
                return [
                    [
                        'Arrival',
                        `Monday, 12 October 2026${shows('check_in_out_times') ? ', from 15:00' : ''}`,
                    ],
                    [
                        'Departure',
                        `Thursday, 15 October 2026${shows('check_in_out_times') ? ', by 12:00' : ''}`,
                    ],
                    ['Length of stay', '3 nights'],
                ];
            case 'rooms':
                return [
                    [
                        'Rooms',
                        `Deluxe King, 2 adults${shows('main_guest') ? ' (Tan Wei Ming)' : ''}`,
                    ],
                    ...(shows('rate_plan')
                        ? [
                              ['Rate plan', 'Bed and breakfast'] as [
                                  string,
                                  string,
                              ],
                          ]
                        : []),
                    ...(shows('inclusions')
                        ? [['Included', 'Breakfast'] as [string, string]]
                        : []),
                ];
            case 'external_reference':
                return [['Your ref', 'BK-559812']];
            case 'total_price':
                return [['Total', 'MYR 2,004.00']];
            case 'deposit_paid':
                return [['Deposit paid', 'MYR 500.00']];
            case 'balance_due':
                return [['Balance due', 'MYR 1,504.00']];
            default:
                return [];
        }
    });
    const paymentLines = [
        ...bankAccounts,
        ...(paymentNotes ? [paymentNotes] : []),
    ];

    return (
        <ConfirmationLetterPreview
            title={title}
            reference="WA1-0142"
            date="2 October 2026"
            propertyName={propertyName}
            recipient={
                shows('recipient')
                    ? [
                          'Tan Wei Ming',
                          '12 Jalan Bunga, 88000 Kota Kinabalu, Malaysia',
                      ]
                    : []
            }
            body={`Dear Tan Wei Ming, thank you for choosing ${propertyName}. We are pleased to confirm your stay.\n\n{{booking_details}}\n\nWe look forward to welcoming you.`}
            placeholderValues={{}}
            bookingHeading="Your booking"
            bookingRows={bookingRows.map(([label, value]) => ({
                label,
                lines: [value],
            }))}
            footer={blocks
                .filter((block) => block.section === 'footer' && block.visible)
                .map((block) =>
                    block.block === 'cancellation_policy'
                        ? {
                              heading: 'Cancellation policy',
                              lines: [
                                  'Free cancellation until 2 days before arrival.',
                              ],
                          }
                        : {
                              heading: 'Payment details',
                              lines:
                                  paymentLines.length > 0
                                      ? paymentLines
                                      : [
                                            'No bank account or payment notes yet.',
                                        ],
                          },
                )}
        />
    );
}
