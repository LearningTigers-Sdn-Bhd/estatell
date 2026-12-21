import { Cable } from 'lucide-react';
import { ManagerBookings } from '@/components/pms/channels/manager-bookings';
import type { ManagerBookingsProps } from '@/components/pms/channels/manager-bookings';
import {
    HotelManagerShell,
    hotelManagerLayout,
} from '@/components/pms/channels/manager-shell';
import { OtaName } from '@/components/pms/channels/ota-logo';
import { EmptyState } from '@/components/pms/empty-state';
import { StatusBadge } from '@/components/pms/status-badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Ota = App.Data.Channels.Dashboard.HotelOtaData;

/**
 * The hotel's Channel Manager, view only: each OTA with its hotel ID and whether it is connected and mapped, then the
 * bookings the OTAs sent. See docs/21-channels/08-channel-manager-pages.md#hotel-page.
 */
export default function ChannelManagerOverview({
    otas,
    ...bookings
}: ManagerBookingsProps & { otas: Ota[] }) {
    return (
        <HotelManagerShell tab="overview">
            <Card>
                <CardHeader>
                    <CardTitle>Connected OTAs</CardTitle>
                </CardHeader>
                <CardContent>
                    {otas.length === 0 ? (
                        <EmptyState
                            icon={Cable}
                            title="No OTA yet"
                            description="The estatell team connects each OTA. Contact them to add one."
                        />
                    ) : (
                        <div className="overflow-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Channel</TableHead>
                                        <TableHead>Hotel ID</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {otas.map((ota) => (
                                        <TableRow key={ota.name}>
                                            <TableCell>
                                                <OtaName name={ota.name} />
                                            </TableCell>
                                            <TableCell className="tabular-nums">
                                                {ota.hotelId ?? (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <span className="flex flex-wrap gap-1.5">
                                                    <StatusBadge
                                                        status={ota.connection}
                                                    />
                                                    <StatusBadge
                                                        status={ota.mapping}
                                                    />
                                                </span>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <h2 className="font-heading text-lg font-semibold">Bookings</h2>
            <ManagerBookings
                bookings={bookings.bookings}
                channels={bookings.channels}
                filters={bookings.filters}
            />
        </HotelManagerShell>
    );
}

ChannelManagerOverview.layout = hotelManagerLayout('overview');
