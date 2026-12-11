import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Mapping = App.Data.Channels.Dashboard.HotelMappingData &
    Partial<App.Data.Channels.Dashboard.AdminMappingData>;

/** The mapped rates of one channel, view only. The OTA codes show when the page has them. */
export function ManagerMappings({
    channel,
    onClose,
}: {
    channel: { name: string; mappings: Mapping[] } | null;
    onClose: () => void;
}) {
    const withCodes =
        channel?.mappings.some(
            (mapping) => mapping.otaRoomCode !== undefined,
        ) ?? false;

    return (
        <Sheet
            open={channel !== null}
            onOpenChange={(next) => !next && onClose()}
        >
            <SheetContent>
                <SheetHeader>
                    <SheetTitle>{channel?.name}</SheetTitle>
                    <SheetDescription>
                        The rooms and rates sold on this channel.
                    </SheetDescription>
                </SheetHeader>
                <div className="overflow-auto px-4 pb-4">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Room type</TableHead>
                                <TableHead>Rate plan</TableHead>
                                <TableHead>Guests</TableHead>
                                {withCodes && (
                                    <TableHead>OTA room / rate</TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {channel?.mappings.map((mapping, position) => (
                                <TableRow key={position}>
                                    <TableCell>{mapping.roomType}</TableCell>
                                    <TableCell>{mapping.ratePlan}</TableCell>
                                    <TableCell className="tabular-nums">
                                        {mapping.occupancy}
                                    </TableCell>
                                    {withCodes && (
                                        <TableCell className="tabular-nums">
                                            {mapping.otaRoomCode} /{' '}
                                            {mapping.otaRateCode}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </SheetContent>
        </Sheet>
    );
}
