import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Mail } from 'lucide-react';
import { Fragment } from 'react';
import {
    GuestEmailsShell,
    guestEmailsBreadcrumbs,
} from '@/components/pms/settings/guest-emails-tabs';
import { GuestEmailReminderSwitch } from '@/components/pms/settings/guest-email-reminder-switch';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { edit } from '@/routes/settings/emails';

type GuestEmail = {
    value: string;
    label: string;
    module: string;
    sent_when: string;
    customised: boolean;
    /** On or off for a reminder; null for an email that is not a reminder. */
    reminder_enabled: boolean | null;
};

/** The emails in the order the server sends them, one group per module. */
function byModule(emails: GuestEmail[]): [string, GuestEmail[]][] {
    const groups = new Map<string, GuestEmail[]>();
    for (const email of emails) {
        groups.set(email.module, [...(groups.get(email.module) ?? []), email]);
    }

    return [...groups.entries()];
}

/**
 * Settings › Emails › Emails: every email the property sends to guests, grouped by the module that sends it. Only emails of
 * features the property uses are listed. A row opens the email's editor. A reminder row also has its on/off switch.
 */
export default function GuestEmailsIndex({
    emails,
    health,
}: {
    emails: GuestEmail[];
    health: App.Data.Notifications.SendingHealthData;
}) {
    return (
        <>
            <Head title="Emails" />

            <GuestEmailsShell activeTab="emails" health={health}>
                <div className="overflow-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Email</TableHead>
                                <TableHead className="w-48">Wording</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {byModule(emails).map(([module, rows]) => (
                                <Fragment key={module}>
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell
                                            colSpan={2}
                                            className="bg-muted/40 text-xs font-medium text-muted-foreground"
                                        >
                                            {module}
                                        </TableCell>
                                    </TableRow>
                                    {rows.map((email) => (
                                        <TableRow
                                            key={email.value}
                                            className="relative"
                                        >
                                            <TableCell className="whitespace-normal">
                                                <span className="flex items-start gap-3">
                                                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                                                        <Mail
                                                            aria-hidden
                                                            className="size-4"
                                                        />
                                                    </span>
                                                    <span className="flex min-w-0 flex-col gap-0.5">
                                                        <Link
                                                            href={edit({
                                                                email: email.value,
                                                            })}
                                                            className="self-start rounded-sm font-medium outline-none after:absolute after:inset-0 focus-visible:ring-2 focus-visible:ring-ring"
                                                        >
                                                            {email.label}
                                                        </Link>
                                                        <span className="text-muted-foreground">
                                                            Sent when:{' '}
                                                            {email.sent_when}
                                                        </span>
                                                    </span>
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <span className="flex items-center justify-between gap-2">
                                                    {email.reminder_enabled !==
                                                        null && (
                                                        <GuestEmailReminderSwitch
                                                            email={email}
                                                        />
                                                    )}
                                                    {email.customised ? (
                                                        <Badge variant="secondary">
                                                            Edited
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="outline">
                                                            Default
                                                        </Badge>
                                                    )}
                                                    <ChevronRight
                                                        aria-hidden
                                                        className="size-4 shrink-0 text-muted-foreground"
                                                    />
                                                </span>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </Fragment>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </GuestEmailsShell>
        </>
    );
}

GuestEmailsIndex.layout = () => ({
    variant: 'fixed',
    breadcrumbs: guestEmailsBreadcrumbs('emails'),
});
