import { Ban, Route, RotateCw, Star, Users } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

type Item = App.Data.Reservations.ReservationListItemData;

function IconWithTooltip({
    icon: Icon,
    label,
    className,
}: {
    icon: LucideIcon;
    label: string;
    className?: string;
}) {
    return (
        <Tooltip>
            <TooltipTrigger
                render={
                    <span
                        role="img"
                        aria-label={label}
                        className="relative z-10 inline-flex shrink-0"
                    />
                }
            >
                <Icon aria-hidden className={cn('size-4', className)} />
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}

/** VIP, blacklisted, repeat guest and group markers. */
export function ReservationMarkers({ reservation }: { reservation: Item }) {
    return (
        <>
            {reservation.isGroup && (
                <IconWithTooltip
                    icon={Users}
                    label="Group"
                    className="text-muted-foreground"
                />
            )}
            {reservation.isVip && (
                <IconWithTooltip
                    icon={Star}
                    label="VIP"
                    className="fill-current text-warning"
                />
            )}
            {reservation.isBlacklisted && (
                <IconWithTooltip
                    icon={Ban}
                    label="Blacklisted"
                    className="text-destructive"
                />
            )}
            {reservation.isRepeat && (
                <IconWithTooltip
                    icon={RotateCw}
                    label="Repeat guest"
                    className="text-muted-foreground"
                />
            )}
        </>
    );
}

/** The booker when it differs from the title (groups), then the internal reference. The list has its own Ref column. */
export function reservationSubtitle(
    reservation: Item,
    { withReference = true }: { withReference?: boolean } = {},
): string {
    return [
        reservation.isGroup || reservation.title !== reservation.bookerName
            ? reservation.bookerName
            : null,
        withReference ? reservation.reference : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

/** The channel's own booking number, labelled and never truncated, so staff can quote it to the OTA. */
export function ExternalReference({
    reservation,
    className,
}: {
    reservation: Item;
    className?: string;
}) {
    if (!reservation.externalReference) {
        return null;
    }

    return (
        <span className={cn('text-xs text-muted-foreground', className)}>
            Ext. ref{' '}
            <span className="font-medium break-all text-foreground tabular-nums">
                {reservation.externalReference}
            </span>
        </span>
    );
}

/**
 * The package a reservation is part of, so staff see it without opening the reservation: a Package badge and the
 * package name on one line, then where the room is billed (a partner stay) or where else the package stays (the
 * seller). Each line keeps to one line and shows the full text on hover.
 */
export function ReservationPackageLine({
    reservation,
    className,
}: {
    reservation: Item;
    className?: string;
}) {
    if (reservation.package === null) {
        return null;
    }

    return (
        <span
            className={cn('flex min-w-0 flex-col gap-0.5 text-xs', className)}
        >
            <span className="flex min-w-0 items-center gap-1.5">
                <Badge variant="secondary" className="shrink-0">
                    <Route data-icon="inline-start" />
                    Package
                </Badge>
                <span
                    className="truncate font-medium"
                    title={reservation.package.name}
                >
                    {reservation.package.name}
                </span>
            </span>
            {reservation.package.detail !== null && (
                <span
                    className="truncate text-muted-foreground"
                    title={reservation.package.detail}
                >
                    {reservation.package.detail}
                </span>
            )}
        </span>
    );
}
