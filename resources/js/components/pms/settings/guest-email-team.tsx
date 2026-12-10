import { Gauge, Mail, MailX, ShieldCheck, Sparkles, Undo2 } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { PanelHeading } from '@/components/pms/panel-heading';
import { StatCard } from '@/components/pms/stat-card';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type Team = App.Data.Platform.GuestEmailTeamData;

/**
 * Admin › Settings › Guest emails: the MillionSend guest team's score over the last 30 days. Every property shares this
 * team. Read-only; MillionSend's webhooks notify admins. See docs/38-guest-emails/08-deliverability.md#for-platform-admins.
 */
export function GuestEmailTeam({ team }: { team: Team | null }) {
    return (
        <section className="flex max-w-4xl flex-col gap-5">
            <PanelHeading
                icon={Mail}
                title={
                    team?.reachable
                        ? `Guest email team · last ${team.windowDays} days`
                        : 'Guest email team'
                }
                description="MillionSend's score of the Estatell Guests team. Every property sends guest emails through it. Updated every 15 minutes."
            />

            {team === null ? (
                <EmptyState
                    icon={MailX}
                    title="No score here"
                    description="Guest emails do not go through MillionSend here, so there is no score."
                />
            ) : !team.reachable ? (
                <Alert>
                    <AlertTitle>MillionSend did not answer</AlertTitle>
                    <AlertDescription>
                        The score could not be read. Reload the page to try
                        again.
                    </AlertDescription>
                </Alert>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        icon={Gauge}
                        label="Team score"
                        value={team.score === null ? '–' : `${team.score}/10`}
                        hint={
                            team.band ? (
                                <StatusBadge status={team.band} />
                            ) : (
                                `${team.emailsSent.toLocaleString()} emails sent`
                            )
                        }
                    />
                    <StatCard
                        icon={Sparkles}
                        label="Content"
                        value={
                            team.contentScore === null
                                ? '–'
                                : `${team.contentScore}/10`
                        }
                        hint="How the wording of guest emails scores"
                    />
                    <StatCard
                        icon={Undo2}
                        label="Outcome"
                        value={
                            team.outcomeScore === null
                                ? '–'
                                : `${team.outcomeScore}/10`
                        }
                        hint={
                            team.outcomeScore === null
                                ? 'Not enough emails yet'
                                : 'Hard bounces and spam reports'
                        }
                    />
                    <StatCard
                        icon={ShieldCheck}
                        label="Sending"
                        value={
                            team.guardrail ? (
                                <StatusBadge status={team.guardrail} />
                            ) : (
                                '–'
                            )
                        }
                        hint={`${team.emailsSent.toLocaleString()} emails sent`}
                    />
                </div>
            )}
        </section>
    );
}
