type Block = App.Data.Property.ConfirmationLetterBlockData;
type BlockName = App.Enums.ConfirmationLetterBlock;

/**
 * A rough picture of the confirmation letter with sample booking details, drawn in the browser from the Layout
 * table, so it follows every click. The printed letter takes the text from the Letters tab.
 */
export function ConfirmationLetterPreview({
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
                        `Sat 12 Oct 2026${shows('check_in_out_times') ? ', from 15:00' : ''}`,
                    ],
                    [
                        'Departure',
                        `Tue 15 Oct 2026${shows('check_in_out_times') ? ', by 12:00' : ''} · 3 nights`,
                    ],
                ];
            case 'rooms':
                return [
                    [
                        'Rooms',
                        [
                            'Deluxe King · 2 adults',
                            shows('rate_plan') && 'Bed and breakfast',
                            shows('inclusions') && 'Breakfast included',
                        ]
                            .filter(Boolean)
                            .join(' · '),
                    ],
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
        <div className="flex flex-col gap-4 rounded-xl border bg-card p-4 text-sm">
            <div className="flex items-start justify-between gap-4 border-b pb-3">
                <span className="font-semibold">{propertyName}</span>
                <div className="flex flex-col items-end gap-0.5 text-right">
                    <span className="font-semibold">{title}</span>
                    <span className="text-muted-foreground tabular-nums">
                        WA1-0142 · 2 Oct 2026
                    </span>
                </div>
            </div>
            {shows('recipient') && (
                <div className="flex flex-col">
                    <span className="font-medium">Tan Wei Ming</span>
                    <span className="text-muted-foreground">
                        12 Jalan Bunga, 88000 Kota Kinabalu, Malaysia
                    </span>
                </div>
            )}
            <p>
                Dear Tan Wei Ming, thank you for choosing {propertyName}. We are
                pleased to confirm your stay.
            </p>
            <section
                aria-label="Your booking (sample)"
                className="flex flex-col gap-2 rounded-lg border bg-muted/40 p-3"
            >
                <h5 className="font-semibold">Your booking</h5>
                <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                    {bookingRows.map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd>{value}</dd>
                        </div>
                    ))}
                </dl>
            </section>
            <p>We look forward to welcoming you.</p>
            {blocks
                .filter((block) => block.section === 'footer' && block.visible)
                .map((block) =>
                    block.block === 'cancellation_policy' ? (
                        <div
                            key={block.block}
                            className="flex flex-col gap-0.5 border-t pt-3"
                        >
                            <span className="font-medium">
                                Cancellation policy
                            </span>
                            <span className="text-muted-foreground">
                                Free cancellation until 2 days before arrival.
                            </span>
                        </div>
                    ) : (
                        <div
                            key={block.block}
                            className="flex flex-col gap-0.5 border-t pt-3"
                        >
                            <span className="font-medium">Payment details</span>
                            {paymentLines.length > 0 ? (
                                paymentLines.map((line) => (
                                    <span
                                        key={line}
                                        className="text-muted-foreground"
                                    >
                                        {line}
                                    </span>
                                ))
                            ) : (
                                <span className="text-muted-foreground">
                                    No bank account or payment notes yet.
                                </span>
                            )}
                        </div>
                    ),
                )}
        </div>
    );
}
