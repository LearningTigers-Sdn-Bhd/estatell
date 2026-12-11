import { HeartPulse, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { PanelHeading } from '@/components/pms/panel-heading';
import { GuestEmailWritingTips } from '@/components/pms/settings/guest-email-writing-tips';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type Health = App.Data.Notifications.SendingHealthData;

/** One figure of the rail: a label and its value, with a warning sign when the figure is past its warning line. */
function Figure({
    label,
    warning = false,
    children,
}: {
    label: string;
    warning?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="flex items-center justify-between gap-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd
                className={
                    warning
                        ? 'inline-flex items-center gap-1 font-medium text-warning-text tabular-nums'
                        : 'tabular-nums'
                }
            >
                {warning && <TriangleAlert aria-hidden className="size-3.5" />}
                {children}
                {warning && <span className="sr-only"> (needs a look)</span>}
            </dd>
        </div>
    );
}

/**
 * The right rail of Settings › Emails, on both tabs: how the property's guest emails did over the last 7 days.
 * Read-only; the server works out every figure and its warning. See docs/38-guest-emails/06-sending.md#sending-health.
 */
export function SendingHealth({ health }: { health: Health }) {
    return (
        <section className="flex flex-col gap-4">
            <PanelHeading
                icon={HeartPulse}
                title="Sending health"
                description={`Your guest emails over the last ${health.days} days.`}
            />

            <dl className="flex flex-col gap-3 px-2 text-sm">
                <Figure label="Content score" warning={health.contentWarning}>
                    {health.contentScore === null ? (
                        '–'
                    ) : (
                        <span className="inline-flex items-center gap-2">
                            {health.contentScore}/10
                            {health.contentBand && (
                                <StatusBadge status={health.contentBand} />
                            )}
                        </span>
                    )}
                </Figure>
                <Figure label="Sent">{health.sent}</Figure>
                <Figure label="Bounced" warning={health.bouncedWarning}>
                    {health.bounced} ({health.bouncedPercent}%)
                </Figure>
                <Figure label="Complaints" warning={health.complaintsWarning}>
                    {health.complaints}
                </Figure>
            </dl>

            <p className="px-2 text-xs text-muted-foreground">
                {health.contentScore === null &&
                    `The content score needs ${health.minSendsForScore} emails. `}
                Bounced: addresses that do not exist. Complaints: guests who
                marked an email as spam.
            </p>

            {health.promotions.length > 0 && (
                <Alert>
                    <TriangleAlert aria-hidden className="text-warning-text" />
                    <AlertTitle>Some emails looked like promotions</AlertTitle>
                    <AlertDescription>
                        <ul className="flex flex-col gap-1">
                            {health.promotions.map((promotion) => (
                                <li key={promotion.email}>
                                    {promotion.count} {promotion.label}{' '}
                                    {promotion.count === 1 ? 'email' : 'emails'}
                                    . Check its wording.
                                </li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}

            {health.bounceDomains.length > 0 && (
                <p className="px-2 text-sm text-muted-foreground">
                    Most bounces:{' '}
                    {health.bounceDomains
                        .map((row) => `${row.domain} (${row.count})`)
                        .join(', ')}
                    . A domain like gmial.com is usually a typo.
                </p>
            )}

            <div className="flex flex-col">
                <GuestEmailWritingTips variant="outline" />
            </div>
        </section>
    );
}
