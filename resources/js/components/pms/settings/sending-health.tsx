import { Ban, Gauge, HeartPulse, Send, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { PanelHeading } from '@/components/pms/panel-heading';
import { GuestEmailWritingTips } from '@/components/pms/settings/guest-email-writing-tips';
import { StatCard } from '@/components/pms/stat-card';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type Health = App.Data.Notifications.SendingHealthData;

/** A muted hint, or a warning line when the figure is past its warning line. */
function Hint({
    warning,
    children,
}: {
    warning: boolean;
    children: ReactNode;
}) {
    if (!warning) {
        return children;
    }

    return (
        <span className="inline-flex items-center gap-1 font-medium text-warning-text">
            <TriangleAlert aria-hidden className="size-3.5" />
            {children}
        </span>
    );
}

/**
 * Settings › Emails › General › Sending health: how the property's guest emails did over the last 7 days. Read-only;
 * the server works out every figure and its warning. See docs/38-guest-emails/06-sending.md#sending-health.
 */
export function SendingHealth({ health }: { health: Health }) {
    return (
        <section className="flex flex-col gap-5 border-t pt-6 pb-6">
            <PanelHeading
                icon={HeartPulse}
                title={`Sending health · last ${health.days} days`}
                description="Bounces, spam reports and the content score of your guest emails."
                actions={<GuestEmailWritingTips />}
            />
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    icon={Gauge}
                    label="Content score"
                    value={
                        health.contentScore === null
                            ? '–'
                            : `${health.contentScore}/10`
                    }
                    hint={
                        health.contentScore === null ? (
                            `Not enough emails yet (${health.minSendsForScore} needed)`
                        ) : (
                            <Hint warning={health.contentWarning}>
                                {health.contentBand && (
                                    <StatusBadge status={health.contentBand} />
                                )}
                            </Hint>
                        )
                    }
                />
                <StatCard
                    icon={Send}
                    label="Sent"
                    value={health.sent}
                    hint="Guest emails that went out"
                />
                <StatCard
                    icon={Ban}
                    label="Bounced"
                    value={`${health.bounced} (${health.bouncedPercent}%)`}
                    hint={
                        <Hint warning={health.bouncedWarning}>
                            Addresses that do not exist
                        </Hint>
                    }
                />
                <StatCard
                    icon={TriangleAlert}
                    label="Complaints"
                    value={health.complaints}
                    hint={
                        <Hint warning={health.complaintsWarning}>
                            Guests who marked an email as spam
                        </Hint>
                    }
                />
            </div>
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
                <p className="text-sm text-muted-foreground">
                    Most bounces:{' '}
                    {health.bounceDomains
                        .map((row) => `${row.domain} (${row.count})`)
                        .join(', ')}
                    . A domain like gmial.com is usually a typo.
                </p>
            )}
        </section>
    );
}
