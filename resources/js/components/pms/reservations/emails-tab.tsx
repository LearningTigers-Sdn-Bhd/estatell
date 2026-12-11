import { Mail } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import {
    formatSentAt,
    GuestEmailCopySheet,
} from '@/components/pms/guest-email-copy-sheet';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Row = App.Data.Notifications.GuestEmailSendRowData;

/**
 * The Emails tab: the guest emails sent about this booking, newest first. A row opens the copy as the guest got it.
 * See docs/38-guest-emails/04-sent-emails.md#emails-tab.
 */
export function EmailsTab({ emails }: { emails: Row[] }) {
    const [copyId, setCopyId] = useState<number | null>(null);

    return (
        <div className="flex flex-col gap-4">
            <div className="flex items-center justify-between gap-3 ps-3 pt-2">
                <h2 className="font-heading text-base font-medium">Emails</h2>
            </div>
            <div className="overflow-hidden rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Sent</TableHead>
                            <TableHead>Email</TableHead>
                            <TableHead>To</TableHead>
                            <TableHead>Status</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {emails.length === 0 ? (
                            <TableRow className="hover:bg-transparent">
                                <TableCell colSpan={4}>
                                    <EmptyState
                                        icon={Mail}
                                        title="No emails sent yet"
                                        description="Emails to the guest about this booking will appear here."
                                    />
                                </TableCell>
                            </TableRow>
                        ) : (
                            emails.map((row) => (
                                <TableRow
                                    key={row.id}
                                    className="cursor-pointer"
                                    onClick={() => setCopyId(row.id)}
                                >
                                    <TableCell className="tabular-nums">
                                        <button
                                            type="button"
                                            className="text-left focus-visible:underline focus-visible:outline-none"
                                            onClick={(event) => {
                                                event.stopPropagation();
                                                setCopyId(row.id);
                                            }}
                                            aria-label={`Open ${row.email} sent ${formatSentAt(row.sentAt)}`}
                                        >
                                            {formatSentAt(row.sentAt)}
                                        </button>
                                    </TableCell>
                                    <TableCell>{row.email}</TableCell>
                                    <TableCell className="max-w-64 truncate">
                                        {row.recipient}
                                        {row.moreRecipients > 0 && (
                                            <span className="text-muted-foreground">
                                                {' '}
                                                +{row.moreRecipients}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <span className="flex flex-wrap items-center gap-2">
                                            <StatusBadge status={row.status} />
                                            {row.reason && (
                                                <span className="text-xs text-muted-foreground">
                                                    {row.reason}
                                                </span>
                                            )}
                                        </span>
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </div>
            <GuestEmailCopySheet
                copyId={copyId}
                prop="guestEmailCopy"
                onClose={() => setCopyId(null)}
            />
        </div>
    );
}
