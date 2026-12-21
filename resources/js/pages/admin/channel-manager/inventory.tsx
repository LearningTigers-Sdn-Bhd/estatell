import { Link, router } from '@inertiajs/react';
import { Building, ChevronDown, RefreshCw, ScrollText } from 'lucide-react';
import { ManagerInventory } from '@/components/pms/channels/manager-inventory';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { adminUrl } from '@/components/pms/channels/manager-tabs';
import { EmptyState } from '@/components/pms/empty-state';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { fullRefresh } from '@/routes/admin/properties/channels';
import { bulk } from '@/routes/rates/calendar';
import { show as viewAs } from '@/routes/view-as';

type Props = AdminManagerProps & {
    grid: App.Data.Channels.Dashboard.InventoryGridData | null;
    check?: App.Data.Channels.Dashboard.InventoryCheckData | null;
    today?: string;
    weekendDays?: number[];
};

export default function AdminChannelManagerInventory({
    grid,
    check,
    today,
    weekendDays,
    ...shell
}: Props) {
    return (
        <AdminManagerShell tab="inventory" {...shell}>
            {grid === null ? (
                <EmptyState
                    icon={Building}
                    title="Choose a property"
                    description="The grid shows one property at a time."
                />
            ) : (
                <ManagerInventory
                    admin
                    grid={grid}
                    check={check}
                    today={today ?? grid.from}
                    weekendDays={weekendDays ?? []}
                    editUrl={(plan, date) =>
                        viewAs.url(shell.selected, {
                            query: {
                                to: bulk.url(shell.selected, {
                                    query: { plan, from: date, to: date },
                                }),
                            },
                        })
                    }
                    onDateChange={(from) =>
                        router.visit(
                            adminUrl('inventory', shell.selected, { from }),
                            { preserveState: true, preserveScroll: true },
                        )
                    }
                    actions={
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                render={<Button variant="outline" />}
                            >
                                Actions
                                <ChevronDown data-icon="inline-end" />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                className="w-auto min-w-44"
                            >
                                <DropdownMenuItem
                                    render={
                                        <Link
                                            href={adminUrl(
                                                'activity',
                                                shell.selected,
                                            )}
                                        />
                                    }
                                >
                                    <ScrollText />
                                    Show logs
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onClick={() =>
                                        router.post(
                                            fullRefresh(shell.selected).url,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <RefreshCw />
                                    Full sync
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    }
                />
            )}
        </AdminManagerShell>
    );
}

AdminChannelManagerInventory.layout = adminManagerLayout('inventory');
