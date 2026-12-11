import { ChevronRight, Mail } from 'lucide-react';
import { Fragment, useState } from 'react';
import { PanelHeading } from '@/components/pms/panel-heading';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Counts = App.Data.Platform.AdminGuestEmailCountsData;

/** Sent, Delivered, Bounced and Content of a month or of one of its emails. */
function CountCells({
    row,
}: {
    row: Pick<
        App.Data.Platform.AdminGuestEmailTypeData,
        'sent' | 'delivered' | 'bounced' | 'contentScore'
    >;
}) {
    return (
        <>
            <TableCell className="text-right tabular-nums">
                {row.sent.toLocaleString()}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {row.delivered.toLocaleString()}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {row.bounced.toLocaleString()}
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {row.contentScore ?? '—'}
            </TableCell>
        </>
    );
}

/**
 * Admin › Property › Emails: the guest emails the property sent each month. Each month row (the whole row, or its chevron)
 * opens to every guest email, with the same columns; all rows start closed. Read-only; the server counts. See docs/38-guest-emails/07-email-counts.md.
 */
export function PropertyEmails({ counts }: { counts: Counts }) {
    const [openMonths, setOpenMonths] = useState<string[]>([]);

    function toggle(month: string) {
        setOpenMonths((current) =>
            current.includes(month)
                ? current.filter((value) => value !== month)
                : [...current, month],
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <PanelHeading
                icon={Mail}
                title="Guest emails sent"
                description={`The last 12 months. Each recipient counts as one email. Delivered and Bounced (hard bounces) come from the mail log, which keeps ${counts.deliveryDays} days.`}
            />

            <div className="overflow-x-auto rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-72">Month</TableHead>
                            <TableHead className="text-right">Sent</TableHead>
                            <TableHead className="text-right">
                                Delivered
                            </TableHead>
                            <TableHead className="text-right">
                                Bounced
                            </TableHead>
                            <TableHead className="text-right">
                                Content
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {counts.months.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={5}
                                    className="py-8 text-center text-muted-foreground"
                                >
                                    No guest emails sent in the last 12 months.
                                </TableCell>
                            </TableRow>
                        )}
                        {counts.months.map((month) => {
                            const isOpen = openMonths.includes(month.month);

                            return (
                                <Fragment key={month.month}>
                                    <TableRow
                                        className="cursor-pointer"
                                        onClick={() => toggle(month.month)}
                                    >
                                        <TableCell className="font-medium">
                                            <span className="flex items-center gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-expanded={isOpen}
                                                    aria-label={`${isOpen ? 'Hide' : 'Show'} the emails of ${month.label}`}
                                                    onClick={(event) => {
                                                        event.stopPropagation();
                                                        toggle(month.month);
                                                    }}
                                                >
                                                    <ChevronRight
                                                        className={
                                                            isOpen
                                                                ? 'rotate-90 transition-transform'
                                                                : 'transition-transform'
                                                        }
                                                    />
                                                </Button>
                                                {month.label}
                                            </span>
                                        </TableCell>
                                        <CountCells row={month} />
                                    </TableRow>
                                    {isOpen &&
                                        month.emails.map((email) => (
                                            <TableRow
                                                key={email.email}
                                                className="bg-muted/40 text-muted-foreground"
                                            >
                                                <TableCell className="ps-11">
                                                    {email.label}
                                                </TableCell>
                                                <CountCells row={email} />
                                            </TableRow>
                                        ))}
                                </Fragment>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
