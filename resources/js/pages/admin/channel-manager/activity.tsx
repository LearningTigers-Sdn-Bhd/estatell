import { Form } from '@inertiajs/react';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { shortTime } from '@/components/pms/channels/manager-time';
import { ManagerUpdates } from '@/components/pms/channels/manager-updates';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { resolve } from '@/routes/admin/properties/channels/alerts';

type Props = AdminManagerProps & {
    updates: Illuminate.LengthAwarePaginator<
        number,
        App.Data.Channels.Dashboard.SentUpdateData
    >;
    alerts: App.Data.Channels.Dashboard.AdminAlertData[];
    status: string;
};

export default function AdminChannelManagerActivity({
    updates,
    alerts,
    status,
    ...shell
}: Props) {
    return (
        <AdminManagerShell tab="activity" {...shell}>
            {alerts.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h2 className="font-heading text-base font-medium">
                        Alerts
                    </h2>
                    <ul className="flex max-h-96 flex-col divide-y overflow-y-auto rounded-xl border">
                        {alerts.map((alert) => (
                            <li
                                key={alert.id}
                                className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-sm"
                            >
                                <span className="w-28 shrink-0 text-muted-foreground tabular-nums">
                                    {shortTime(alert.createdAt)}
                                </span>
                                <span className="font-medium">
                                    {alert.propertyName}
                                </span>
                                <StatusBadge status={alert.event} />
                                <span className="min-w-0 flex-1 text-muted-foreground">
                                    {alert.detail}
                                </span>
                                {alert.resolvedAt ? (
                                    <span className="text-muted-foreground">
                                        Closed {shortTime(alert.resolvedAt)}
                                    </span>
                                ) : (
                                    <Form
                                        {...resolve.form({
                                            property: alert.propertyCode,
                                            alert: alert.id,
                                        })}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                size="sm"
                                                variant="outline"
                                                disabled={processing}
                                                focusableWhenDisabled
                                            >
                                                {processing && (
                                                    <Spinner data-icon="inline-start" />
                                                )}
                                                Close
                                            </Button>
                                        )}
                                    </Form>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <section className="flex flex-col gap-2">
                <h2 className="font-heading text-base font-medium">
                    Updates to the channels
                </h2>
                <ManagerUpdates
                    updates={updates}
                    status={status}
                    admin
                    showProperty={shell.selected === ''}
                />
            </section>
        </AdminManagerShell>
    );
}

AdminChannelManagerActivity.layout = adminManagerLayout('activity');
