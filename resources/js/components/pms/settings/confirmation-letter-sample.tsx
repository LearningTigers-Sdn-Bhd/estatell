import type { DocumentSampleProps } from '@/components/pms/settings/document-sample-preview';
import {
    PrintLetterhead,
    printStyles,
} from '@/components/pms/settings/print-letterhead';

type Block = App.Data.Property.ConfirmationLetterBlockData;
type BlockName = App.Enums.ConfirmationLetterBlock;

/**
 * A browser drawing of `pdf/confirmation-letter.blade.php` with sample booking details, from the Layout table, so it
 * follows every click. The parts sit where the PDF prints them. The printed letter takes the text from the Letters
 * tab. Change both files together.
 */
export function ConfirmationLetterSample({
    title,
    blocks,
    look,
    sample,
    bankAccounts,
}: {
    title: string;
    /** In letter order. */
    blocks: Block[];
    /** The Print configuration settings: font, sizes, letterhead switches, payment notes and footer. */
    look: App.Data.Property.PrintSettingsData;
    sample: DocumentSampleProps;
    bankAccounts: string[];
}) {
    const { profile, taxes, fonts, currency } = sample;
    const styles = printStyles(look, fonts);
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
    const paymentLines = [
        ...bankAccounts,
        ...(look.bankDetails ? [look.bankDetails] : []),
    ];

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
        <div
            className="flex flex-col rounded-xl border bg-card p-4 text-card-foreground"
            style={styles.body}
        >
            <PrintLetterhead
                settings={look}
                profile={profile}
                taxes={taxes}
                fonts={fonts}
            >
                <p className="pb-1 font-bold" style={styles.title}>
                    {title}
                </p>
                <p className="tabular-nums">WA1-0142</p>
                <p
                    className="text-muted-foreground tabular-nums"
                    style={styles.small}
                >
                    2 October 2026
                </p>
            </PrintLetterhead>
            {shows('recipient') && (
                <div className="mt-4">
                    <p>Tan Wei Ming</p>
                    <p style={styles.small}>
                        12 Jalan Bunga, 88000 Kota Kinabalu, Malaysia
                    </p>
                </div>
            )}
            <div className="mt-4 flex flex-col gap-2">
                <p>Dear Tan Wei Ming,</p>
                <p>
                    Thank you for choosing {profile.name}. We are pleased to
                    confirm your stay.
                </p>
            </div>
            {bookingRows.length > 0 && (
                <section className="mt-3 mb-3">
                    <p className="font-bold" style={styles.heading}>
                        Your booking
                    </p>
                    <dl className="mt-2 flex flex-col gap-1">
                        {bookingRows.map(([label, value]) => (
                            <div key={label} className="flex">
                                <dt className="w-24 shrink-0 text-muted-foreground">
                                    {label}
                                </dt>
                                <span aria-hidden="true" className="w-3">
                                    :
                                </span>
                                <dd className="min-w-0 flex-1">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </section>
            )}
            <p>We look forward to welcoming you.</p>
            {footer.map((block, index) => (
                <div
                    key={block.heading}
                    className={index === 0 ? 'mt-6' : 'mt-4'}
                >
                    <p className="font-bold" style={styles.heading}>
                        {block.heading}
                    </p>
                    {block.lines.map((line) => (
                        <p
                            key={line}
                            className="whitespace-pre-line"
                            style={styles.small}
                        >
                            {line}
                        </p>
                    ))}
                </div>
            ))}
            {look.footerText && (
                <p
                    className="mt-6 text-center text-muted-foreground"
                    style={styles.small}
                >
                    {look.footerText}
                </p>
            )}
        </div>
    );
}
