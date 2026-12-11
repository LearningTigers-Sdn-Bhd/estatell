import { router } from '@inertiajs/react';
import { Building } from 'lucide-react';
import { ManagerInventory } from '@/components/pms/channels/manager-inventory';
import {
    AdminManagerShell,
    adminManagerLayout,
} from '@/components/pms/channels/manager-shell';
import type { AdminManagerProps } from '@/components/pms/channels/manager-shell';
import { adminUrl } from '@/components/pms/channels/manager-tabs';
import { EmptyState } from '@/components/pms/empty-state';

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
                    grid={grid}
                    check={check}
                    today={today ?? grid.from}
                    weekendDays={weekendDays ?? []}
                    onDateChange={(from) =>
                        router.visit(
                            adminUrl('inventory', shell.selected, { from }),
                            { preserveState: true, preserveScroll: true },
                        )
                    }
                />
            )}
        </AdminManagerShell>
    );
}

AdminChannelManagerInventory.layout = adminManagerLayout('inventory');
