import { Link, router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { ManagerInventory } from '@/components/pms/channels/manager-inventory';
import {
    HotelManagerShell,
    hotelManagerLayout,
} from '@/components/pms/channels/manager-shell';
import { buttonVariants } from '@/components/ui/button';
import { inventory } from '@/routes/channel-manager';
import { calendar } from '@/routes/rates';

type Props = {
    grid: App.Data.Channels.Dashboard.InventoryGridData;
    check?: App.Data.Channels.Dashboard.InventoryCheckData | null;
    today: string;
    weekendDays: number[];
    canOpenRates: boolean;
};

export default function ChannelManagerInventory({
    grid,
    check,
    today,
    weekendDays,
    canOpenRates,
}: Props) {
    return (
        <HotelManagerShell tab="inventory">
            <ManagerInventory
                grid={grid}
                check={check}
                today={today}
                weekendDays={weekendDays}
                onDateChange={(from) =>
                    router.visit(
                        inventory.url(undefined, { query: { from } }),
                        { preserveState: true, preserveScroll: true },
                    )
                }
                actions={
                    canOpenRates && (
                        <Link
                            href={calendar.url(undefined, {
                                query: {
                                    from: grid.from,
                                    to: grid.dates[grid.dates.length - 1],
                                },
                            })}
                            className={buttonVariants({ size: 'sm' })}
                        >
                            <Pencil data-icon="inline-start" />
                            Edit rates
                        </Link>
                    )
                }
            />
        </HotelManagerShell>
    );
}

ChannelManagerInventory.layout = hotelManagerLayout('inventory');
