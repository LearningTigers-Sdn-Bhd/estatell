import { ExternalLink } from 'lucide-react';
import type { ReactNode } from 'react';
import type { FontStyleOption } from '@/components/pms/settings/print-general-form';
import {
    PrintLetterhead,
    printStyles,
} from '@/components/pms/settings/print-letterhead';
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
    /** Only the booking summary has it: its lines have a quantity and a unit price, and with this on their tax too. */
    showTaxColumns?: boolean;
    showAmountInWords: boolean;
};

/** What both settings pages send for the sample, beside their own switches. Built by `SampleDocument::previewProps()`. */
export type DocumentSampleProps = {
    profile: App.Data.Property.PropertyProfileData;
    taxes: App.Data.Property.PrintTaxData[];
    fonts: FontStyleOption[];
    currency: string;
    /** The sample total in words. */
    totalInWords: string;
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
type Row = {
    dates: string;
    room: string;
    text: string;
    amount: number;
    /** The text without the nights and price, for the booking summary's Qty and Unit price. */
    description: string;
    /** Null on a Summary row, which has no unit price. */
    quantity: number | null;
};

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
        description: run.first.text,
        quantity: run.count,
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

    const text = `${nights[0].summary} · ${count} ${count === 1 ? 'night' : 'nights'}`;

    return {
        room: nights[0].room,
        dates: first === last ? `${first} Oct` : `${first}–${last} Oct`,
        text,
        amount: nights.reduce((sum, night) => sum + night.amount, 0),
        description: text,
        quantity: null,
    };
}

/**
 * A browser drawing of `pdf/document-sample.blade.php` from the form state: a booking summary or an invoice. It prints
 * the same parts in the same places as the PDF. Browser fonts differ from dompdf fonts, so lines can break elsewhere.
 * Open sample PDF shows the real output of the saved settings. Change both files together.
 */
export function DocumentSamplePreview({
    title,
    look,
    settings,
    sample,
    notTaxInvoice = false,
    showCancellationPolicy,
    bankAccounts,
    paymentNotes,
    billToLines = [],
    sampleHref,
}: {
    title: string;
    /** The Print configuration settings: font, sizes, table style, letterhead switches and footer. */
    look: App.Data.Property.PrintSettingsData;
    settings: DocumentLineSwitches;
    sample: DocumentSampleProps;
    notTaxInvoice?: boolean;
    showCancellationPolicy: boolean;
    /** Empty when the document prints no bank accounts. */
    bankAccounts: string[];
    paymentNotes: string | null;
    /** Printed under the payer's name. */
    billToLines?: string[];
    sampleHref: string;
}) {
    const {
        profile,
        taxes: printTaxes,
        fonts,
        currency,
        totalInWords,
    } = sample;
    const styles = printStyles(look, fonts);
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
    const proforma = settings.showTaxColumns !== undefined;
    const taxColumns = settings.showTaxColumns === true;
    const cells: (row: Row) => Record<string, ReactNode> = proforma
        ? proformaCells
        : lineCells;
    const totals = [
        { label: 'Gross', amount: 1800, strong: false },
        ...taxLines.map((tax) => ({ ...tax, strong: false })),
        { label: 'Total amount', amount: total, strong: true },
        { label: 'Payment', amount: 0, strong: false },
        { label: 'Balance due', amount: total, strong: true },
    ];
    const strip = [
        {
            label: 'Bill to',
            value: 'Acme Travel Sdn Bhd',
            lines: billToLines,
        },
        { label: 'Stay', value: '12–15 Oct 2026', lines: [] },
        { label: 'Guests', value: '2 adults', lines: [] },
        { label: 'Rooms', value: '2', lines: [] },
    ];

    return (
        <div className="flex flex-col gap-3">
            <div
                className="flex flex-col rounded-xl border bg-card p-4 text-card-foreground"
                style={styles.body}
            >
                <PrintLetterhead
                    settings={look}
                    profile={profile}
                    taxes={printTaxes}
                    fonts={fonts}
                >
                    <p className="pb-1 font-bold" style={styles.title}>
                        {title}
                    </p>
                    <p className="text-muted-foreground" style={styles.small}>
                        Sample
                    </p>
                    {notTaxInvoice && (
                        <p
                            className="text-muted-foreground"
                            style={styles.small}
                        >
                            Not a tax invoice
                        </p>
                    )}
                </PrintLetterhead>
                <div className="mt-4 grid grid-cols-4 gap-3">
                    {strip.map((cell) => (
                        <div key={cell.label} className="min-w-0">
                            <p
                                className="pb-1 text-muted-foreground"
                                style={styles.small}
                            >
                                {cell.label}
                            </p>
                            <p>{cell.value}</p>
                            {cell.lines.map((line) => (
                                <p key={line} style={styles.small}>
                                    {line}
                                </p>
                            ))}
                        </div>
                    ))}
                </div>
                <PrintSampleTable
                    tableStyle={look.tableStyle}
                    className="mt-4"
                    showHead={showRoom || proforma}
                    columns={
                        proforma
                            ? proformaColumns(showRoom, taxColumns)
                            : lineColumns(showRoom)
                    }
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
                                          .map(cells),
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
                                    ).map(cells),
                                }))
                              : [
                                    {
                                        rows: rowsFor(
                                            flat,
                                            settings.nightlyBreakdown,
                                        ).map(cells),
                                    },
                                ]
                    }
                    summaryAlign="right"
                    summary={
                        proforma
                            ? []
                            : taxLines.map((tax) => ({
                                  label: tax.label,
                                  amount: money(tax.amount),
                              }))
                    }
                    total={
                        proforma
                            ? undefined
                            : {
                                  label: `Total ${currency}`,
                                  amount: money(total),
                              }
                    }
                />
                {proforma && (
                    <div className="mt-2 grid grid-cols-2 items-end gap-4">
                        <p
                            className="text-balance text-muted-foreground"
                            style={styles.small}
                        >
                            {settings.showAmountInWords && totalInWords}
                        </p>
                        <dl className="flex flex-col tabular-nums">
                            {totals.map((line) => (
                                <div
                                    key={line.label}
                                    className={cn(
                                        'flex justify-between gap-2',
                                        line.strong &&
                                            'border-t border-t-foreground font-bold',
                                    )}
                                >
                                    <dt>
                                        {line.label} ({currency})
                                    </dt>
                                    <dd>{money(line.amount)}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                )}
                {settings.showAmountInWords && !proforma && (
                    <p
                        className="mt-2 text-muted-foreground"
                        style={styles.small}
                    >
                        {totalInWords}
                    </p>
                )}
                {showCancellationPolicy && (
                    <div className="mt-6">
                        <p className="font-bold" style={styles.heading}>
                            Cancellation policy
                        </p>
                        <p style={styles.small}>
                            Free cancellation until 2 days before arrival. After
                            that, one night is charged.
                        </p>
                    </div>
                )}
                {(bankAccounts.length > 0 || paymentNotes) && (
                    <div className="mt-4">
                        <p className="font-bold" style={styles.heading}>
                            Payment details
                        </p>
                        {bankAccounts.map((line) => (
                            <p key={line} style={styles.small}>
                                {line}
                            </p>
                        ))}
                        {paymentNotes && (
                            <p
                                className="whitespace-pre-line"
                                style={styles.small}
                            >
                                {paymentNotes}
                            </p>
                        )}
                    </div>
                )}
                {look.footerText && (
                    <p
                        className="mt-6 text-center text-muted-foreground"
                        style={styles.small}
                    >
                        {look.footerText}
                    </p>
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
            className: 'w-22/100 whitespace-nowrap text-muted-foreground',
        },
        ...(showRoom
            ? [{ key: 'room', label: 'Room', className: 'w-10/100' }]
            : []),
        { key: 'text', label: 'Description' },
        {
            key: 'amount',
            label: 'Amount',
            align: 'right' as const,
            className: 'w-22/100',
        },
    ];
}

function lineCells(row: Row) {
    return { ...row, amount: money(row.amount) };
}

/** The columns of the PDF proforma. Every sample line has the 8% service tax; the tourism tax is only in the totals. */
function proformaColumns(
    showRoom: boolean,
    taxColumns: boolean,
): PrintSampleColumn[] {
    const number = (key: string, label: string): PrintSampleColumn => ({
        key,
        label,
        align: 'right',
        className: 'whitespace-normal',
    });

    return [
        {
            key: 'dates',
            label: 'Date',
            className: 'whitespace-nowrap text-muted-foreground',
        },
        ...(showRoom ? [{ key: 'room', label: 'Room' }] : []),
        { key: 'text', label: 'Description' },
        number('quantity', 'Qty'),
        number('unitPrice', 'Unit price'),
        ...(taxColumns
            ? [
                  number('net', 'Total excl. SST'),
                  number('rate', 'Tax rate'),
                  number('tax', 'SST'),
                  number('gross', 'Total incl. SST'),
              ]
            : [number('net', 'Total')]),
    ];
}

function proformaCells(row: Row) {
    const tax = row.amount * 0.08;

    return {
        dates: row.dates,
        room: row.room,
        text: row.description,
        quantity: row.quantity ?? '',
        unitPrice:
            row.quantity === null ? '' : money(row.amount / row.quantity),
        net: money(row.amount),
        rate: '8%',
        tax: money(tax),
        gross: money(row.amount + tax),
    };
}
