import { usePage } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    FileSpreadsheet,
    FileText,
    FileType,
    Info,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { toast } from '@/components/ui/toast';
import { postDownload } from '@/lib/post-download';
import { cn } from '@/lib/utils';
import { pdf, spreadsheet } from '@/routes/reports';

/**
 * Exports a report as PDF, CSV or Excel. The browser sends the dates, the sort and the selected row keys, never row
 * data. With no row keys the server exports every row that matches the dates. The PDF opens in a new tab through a
 * native form POST; CSV and Excel download through `postDownload`. `filter` sends a page's own filters as `filter[...]`
 * (the reservations list), and `params` other page values as they are (its `group_by`). With `blockedReason` the three formats are disabled and the reason shows in the menu.
 * `children` adds items after a separator, such as a link to a matching report.
 */
export function ReportExportMenu({
    report,
    dates,
    sort,
    rowKeys,
    side = 'bottom',
    pdfUrl,
    spreadsheetUrl,
    label = 'Export',
    filter = {},
    params = {},
    blockedReason,
    iconOnPhone = false,
    children,
}: {
    report: App.Enums.ReportKey;
    /** The date fields of the report page: `from` and `to`, or `date` for a report of one date. */
    dates: Record<string, string>;
    sort: string;
    rowKeys: string[];
    /** Shows only the icon on a phone, for a crowded toolbar. */
    iconOnPhone?: boolean;
    /** Where the menu opens. The floating bulk action bar opens it upwards. */
    side?: 'top' | 'bottom';
    /** Own export routes, for a page whose users do not have `reports.view`. Default: the shared report routes. */
    pdfUrl?: string;
    spreadsheetUrl?: string;
    /** The button text. Default: Export. */
    label?: string;
    /** A page's own filters, sent as `filter[name]`. */
    filter?: Record<string, string>;
    /** Other page values, sent under their own name, such as `group_by`. */
    params?: Record<string, string>;
    /** Why the page cannot export now, for example "Pick dates to export." The formats are disabled. */
    blockedReason?: string;
    /** Extra items after a separator. */
    children?: ReactNode;
}) {
    const { csrfToken } = usePage().props;
    const formRef = useRef<HTMLFormElement>(null);
    const [busy, setBusy] = useState(false);

    const download = (format: 'csv' | 'xlsx') => {
        setBusy(true);
        postDownload(spreadsheetUrl ?? spreadsheet.url({ report }), {
            format,
            ...dates,
            ...(Object.keys(filter).length > 0 ? { filter } : {}),
            ...params,
            sort,
            ...(rowKeys.length > 0 ? { rowKeys } : {}),
        })
            .catch((error: Error) =>
                toast.add({ title: error.message, type: 'error' }),
            )
            .finally(() => setBusy(false));
    };

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger
                    render={
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            focusableWhenDisabled
                        />
                    }
                >
                    {busy ? (
                        <Spinner data-icon="inline-start" />
                    ) : (
                        <Download data-icon="inline-start" />
                    )}
                    <span className={cn(iconOnPhone && 'max-sm:sr-only')}>
                        {label}
                    </span>
                    <ChevronDown
                        data-icon="inline-end"
                        className={cn(iconOnPhone && 'max-sm:hidden')}
                    />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" side={side} className="w-56">
                    <DropdownMenuGroup>
                        {blockedReason !== undefined && (
                            <DropdownMenuLabel className="flex items-start gap-2 font-normal whitespace-normal">
                                <Info
                                    aria-hidden
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                {blockedReason}
                            </DropdownMenuLabel>
                        )}
                        <DropdownMenuItem
                            disabled={blockedReason !== undefined}
                            onClick={() => formRef.current?.submit()}
                        >
                            <FileText aria-hidden />
                            PDF
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            disabled={blockedReason !== undefined}
                            onClick={() => download('csv')}
                        >
                            <FileType aria-hidden />
                            CSV
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            disabled={blockedReason !== undefined}
                            onClick={() => download('xlsx')}
                        >
                            <FileSpreadsheet aria-hidden />
                            Excel
                        </DropdownMenuItem>
                    </DropdownMenuGroup>
                    {children && (
                        <>
                            <DropdownMenuSeparator />
                            {children}
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <form
                ref={formRef}
                method="post"
                action={pdfUrl ?? pdf.url({ report })}
                target="_blank"
                hidden
            >
                <input type="hidden" name="_token" value={csrfToken} />
                {Object.entries(dates).map(([name, value]) => (
                    <input key={name} type="hidden" name={name} value={value} />
                ))}
                {Object.entries(filter).map(([name, value]) => (
                    <input
                        key={name}
                        type="hidden"
                        name={`filter[${name}]`}
                        value={value}
                    />
                ))}
                {Object.entries(params).map(([name, value]) => (
                    <input key={name} type="hidden" name={name} value={value} />
                ))}
                <input type="hidden" name="sort" value={sort} />
                {rowKeys.map((key) => (
                    <input
                        key={key}
                        type="hidden"
                        name="rowKeys[]"
                        value={key}
                    />
                ))}
            </form>
        </>
    );
}
