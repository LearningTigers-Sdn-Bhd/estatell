import { ConfirmationLetterPreview } from '@/components/pms/confirmation-letter-preview';

type Block = App.Data.Property.ConfirmationLetterBlockData;
type BlockName = App.Enums.ConfirmationLetterBlock;

/** The letter with sample booking details, from the Layout table, so it follows every click. The printed letter takes the text from the Letters tab. */
export function ConfirmationLetterSample({
    title,
    blocks,
    look,
    propertyName,
    currency,
    paymentLines,
}: {
    title: string;
    /** In letter order. */
    blocks: Block[];
    /** The Print design. */
    look: App.Data.Property.PrintLookData;
    propertyName: string;
    currency: string;
    /** The bank accounts and the payment notes. */
    paymentLines: string[];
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
                return [['Total', `${currency} 2,004.00`]];
            case 'deposit_paid':
                return [['Deposit paid', `${currency} 500.00`]];
            case 'balance_due':
                return [['Balance due', `${currency} 1,504.00`]];
            default:
                return [];
        }
    });
    const footer = blocks
        .filter((block) => block.section === 'footer' && block.visible)
        .map((block) =>
            block.block === 'cancellation_policy'
                ? {
                      heading: 'Cancellation policy',
                      lines: ['Free cancellation until 2 days before arrival.'],
                  }
                : {
                      heading: 'Payment details',
                      lines:
                          paymentLines.length > 0
                              ? paymentLines
                              : ['No bank account or payment notes yet.'],
                  },
        );

    return (
        <ConfirmationLetterPreview
            look={look}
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
            body={[
                'Dear {{guest_name}},',
                'Thank you for choosing {{property_name}}. We are pleased to confirm your stay.',
                '{{booking_details}}',
                'We look forward to welcoming you.',
            ].join('\n\n')}
            placeholderValues={{
                guest_name: 'Tan Wei Ming',
                property_name: propertyName,
            }}
            bookingHeading="Your booking"
            bookingRows={bookingRows.map(([label, value]) => ({
                label,
                lines: [value],
            }))}
            footer={footer}
        />
    );
}
