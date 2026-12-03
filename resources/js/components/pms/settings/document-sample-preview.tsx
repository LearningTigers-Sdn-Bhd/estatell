import { ExternalLink } from 'lucide-react';
import type { FontStyleOption } from '@/components/pms/settings/print-general-form';
import type { PrintSampleColumn } from '@/components/pms/settings/print-sample-table';
import { PrintSampleTable } from '@/components/pms/settings/print-sample-table';
import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** The switches that change the sample lines. */
export type DocumentLineSwitches = {
    showUnitOnLines: boolean;
    nightlyBreakdown: boolean;
    /** The booking summary's Summary detail level: one row per unit with its total. */
    oneRowPerUnit?: boolean;
    taxBreakdown: boolean;
    showAmountInWords: boolean;
};

type Night = {
    unit: string;
    /** The unit's row at the Summary detail level. */
    summary: string;
    room: string;
    day: number;
    text: string;
    unitAmount: number;
    amount: number;
    nightly: boolean;
};
type Row = { dates: string; room: string; text: string; amount: number };

const money = (amount: number) =>
    amount.toLocaleString('en-MY', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

const sampleNights: Night[] = [
    ...[12, 13, 14].map((day) => ({
        unit: 'Room 103 · Tan Wei Ming',
        summary: 'Room 103 · Deluxe King',
        room: '103',
        day,
        text: 'Room',
        unitAmount: 250,
        amount: 250,
        nightly: true,
    })),
    {
        unit: 'Room 103 · Tan Wei Ming',
        summary: 'Room 103 · Deluxe King',
        room: '103',
        day: 13,
        text: 'Island hopping trip',
        unitAmount: 360,
        amount: 360,
        nightly: false,
    },
    ...[12, 13, 14].map((day) => ({
        unit: 'Room 104 · Lee Mei Ling',
        summary: 'Room 104 · Twin',
        room: '104',
        day,
        text: 'Room',
        unitAmount: 230,
        amount: 230,
        nightly: true,
    })),
];

const taxes = [
    { label: 'Service tax 8%', amount: 144 },
    { label: 'Tourism tax', amount: 60 },
];

/** Merges equal consecutive nights of one unit, like the PDF line grouper. */
function rowsFor(nights: Night[], nightly: boolean): Row[] {
    const runs: { first: Night; last: Night; count: number; sum: number }[] =
        [];

    for (const night of nights) {
        const run = runs.find(
            (candidate) =>
                night.nightly &&
                !nightly &&
                candidate.first.unit === night.unit &&
                candidate.first.text === night.text &&
                candidate.first.unitAmount === night.unitAmount &&
                candidate.last.day + 1 === night.day,
        );

        if (run) {
            run.last = night;
            run.count += 1;
            run.sum += night.amount;
        } else {
            runs.push({
                first: night,
                last: night,
                count: 1,
                sum: night.amount,
            });
        }
    }

    return runs.map((run) => ({
        room: run.first.room,
        dates:
            run.count === 1
                ? `${run.first.day} Oct`
                : `${run.first.day}–${run.last.day} Oct`,
        text:
            run.count === 1
                ? run.first.text
                : `${run.first.text}, ${run.count} nights × ${money(run.first.unitAmount)}`,
        amount: run.sum,
    }));
}

/** One row per unit with the sum of its charges, like the PDF line grouper at the Summary detail level. */
function summaryRowFor(nights: Night[]): Row {
    const days = nights.map((night) => night.day);
    const first = Math.min(...days);
    const last = Math.max(...days);
    const count = new Set(
        nights.filter((night) => night.nightly).map((night) => night.day),
    ).size;

    return {
        room: nights[0].room,
        dates: first === last ? `${first} Oct` : `${first}–${last} Oct`,
        text: `${nights[0].summary} · ${count} ${count === 1 ? 'night' : 'nights'}`,
        amount: nights.reduce((sum, night) => sum + night.amount, 0),
    };
}

/**
 * A browser drawing of a sample document from the form state: a booking summary or an invoice. Browser fonts differ
 * from dompdf fonts, so it is close but not exact; Open sample PDF shows the real output of the saved settings.
 */
export function DocumentSamplePreview({
    title,
    look,
    settings,
    fonts,
    propertyName,
    showCancellationPolicy,
    bankAccounts,
    paymentNotes,
    billToLines = [],
    sampleHref,
}: {
    title: string;
    /** The Print design look: font and table style. */
    look: Pick<App.Data.Property.PrintSettingsData, 'font' | 'tableStyle'>;
    settings: DocumentLineSwitches;
    fonts: FontStyleOption[];
    propertyName: string;
    showCancellationPolicy: boolean;
    /** Empty when the document prints no bank accounts. */
    bankAccounts: string[];
    paymentNotes: string | null;
    /** Printed under the payer's name. */
    billToLines?: string[];
    sampleHref: string;
}) {
    const font = fonts.find((option) => option.value === look.font);
    const units = [...new Set(sampleNights.map((night) => night.unit))];
    const flat = [...sampleNights].sort(
        (a, b) => a.day - b.day || a.room.localeCompare(b.room),
    );
    // Two units in the sample, so the Room column shows whenever the lines are one list.
    const showRoom = !settings.oneRowPerUnit && !settings.showUnitOnLines;
    const taxLines = settings.taxBreakdown
        ? taxes
        : [
              {
                  label: 'Tax',
                  amount: taxes.reduce((sum, tax) => sum + tax.amount, 0),
              },
          ];
    const total = 2004;

    return (
        <div className="flex flex-col gap-3">
            <div
                className="flex flex-col gap-3 rounded-xl border bg-card p-4 text-sm text-card-foreground"
                style={{ fontFamily: font?.bodyFamily }}
            >
                <p
                    className="text-base font-bold"
                    style={{ fontFamily: font?.headingFamily }}
                >
                    {propertyName}
                </p>
                <p className="text-xs text-muted-foreground">
                    {title} · Sample
                </p>
                <div className="grid grid-cols-2 gap-2 text-xs">
                    <div>
                        <p className="text-muted-foreground">Bill to</p>
                        <p>Acme Travel Sdn Bhd</p>
                        {billToLines.map((line) => (
                            <p key={line} className="text-muted-foreground">
                                {line}
                            </p>
                        ))}
                    </div>
                    <div>
                        <p className="text-muted-foreground">Stay</p>
                        <p>12–15 Oct</p>
                    </div>
                </div>
                <PrintSampleTable
                    tableStyle={look.tableStyle}
                    className="text-sm"
                    showHead={showRoom}
                    columns={lineColumns(showRoom)}
                    groups={
                        settings.oneRowPerUnit
                            ? [
                                  {
                                      rows: units
                                          .map((unit) =>
                                              summaryRowFor(
                                                  sampleNights.filter(
                                                      (night) =>
                                                          night.unit === unit,
                                                  ),
                                              ),
                                          )
                                          .map(lineCells),
                                  },
                              ]
                            : settings.showUnitOnLines
                              ? units.map((unit) => ({
                                    heading: unit,
                                    rows: rowsFor(
                                        sampleNights.filter(
                                            (night) => night.unit === unit,
                                        ),
                                        settings.nightlyBreakdown,
                                    ).map(lineCells),
                                }))
                              : [
                                    {
                                        rows: rowsFor(
                                            flat,
                                            settings.nightlyBreakdown,
                                        ).map(lineCells),
                                    },
                                ]
                    }
                    summaryAlign="right"
                    summary={taxLines.map((tax) => ({
                        label: tax.label,
                        amount: money(tax.amount),
                    }))}
                    total={{ label: 'Total MYR', amount: money(total) }}
                />
                {settings.showAmountInWords && (
                    <p className="-mt-2 text-xs text-muted-foreground">
                        Ringgit Malaysia two thousand and four only
                    </p>
                )}
                {showCancellationPolicy && (
                    <div className="border-t pt-2">
                        <p className="font-bold">Cancellation policy</p>
                        <p className="text-xs text-muted-foreground">
                            Free cancellation until 2 days before arrival. After
                            that, one night is charged.
                        </p>
                    </div>
                )}
                {(bankAccounts.length > 0 || paymentNotes) && (
                    <div
                        className={cn(
                            'pt-2',
                            !showCancellationPolicy && 'border-t',
                        )}
                    >
                        <p className="font-bold">Payment details</p>
                        {bankAccounts.map((line) => (
                            <p
                                key={line}
                                className="text-xs text-muted-foreground"
                            >
                                {line}
                            </p>
                        ))}
                        {paymentNotes && (
                            <p className="text-xs whitespace-pre-line text-muted-foreground">
                                {paymentNotes}
                            </p>
                        )}
                    </div>
                )}
            </div>
            <a
                href={sampleHref}
                target="_blank"
                rel="noreferrer"
                className={buttonVariants({
                    variant: 'outline',
                    className: 'self-start',
                })}
            >
                <ExternalLink data-icon="inline-start" />
                Open sample PDF
            </a>
        </div>
    );
}

/** The columns of the PDF lines partial: Room shows only when the lines are one list. */
function lineColumns(showRoom: boolean): PrintSampleColumn[] {
    return [
        {
            key: 'dates',
            label: 'Date',
            className: 'w-16 whitespace-nowrap text-muted-foreground',
        },
        ...(showRoom
            ? [{ key: 'room', label: 'Room', className: 'w-10' }]
            : []),
        { key: 'text', label: 'Description' },
        { key: 'amount', label: 'Amount', align: 'right' as const },
    ];
}

function lineCells(row: Row) {
    return { ...row, amount: money(row.amount) };
}
