import { Mail } from 'lucide-react';
import { PanelHeading } from '@/components/pms/panel-heading';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Counts = App.Data.Platform.AdminGuestEmailCountsData;

/**
 * Admin › Property › Emails: the guest emails the property sent each month, and this month by email. Read-only; the
 * server counts. See docs/38-guest-emails/07-email-counts.md.
 */
export function PropertyEmails({ counts }: { counts: Counts }) {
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
                            <TableHead>Month</TableHead>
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
                        {counts.months.map((month) => (
                            <TableRow key={month.month}>
                                <TableCell className="font-medium">
                                    {month.label}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {month.sent.toLocaleString()}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {month.delivered.toLocaleString()}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {month.bounced.toLocaleString()}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {month.contentScore ?? '—'}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            {counts.byEmail.length > 0 && (
                <p className="ps-2 text-sm text-muted-foreground">
                    <span className="font-medium text-foreground">
                        {counts.thisMonthLabel} by email:
                    </span>{' '}
                    {counts.byEmail
                        .map(
                            (row) =>
                                `${row.label} ${row.count.toLocaleString()}`,
                        )
                        .join(' · ')}
                </p>
            )}
        </div>
    );
}
