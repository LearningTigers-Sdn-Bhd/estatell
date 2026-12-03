import {
    ArchiveX,
    BanknoteX,
    BedDouble,
    Bell,
    Bot,
    Building,
    CalendarClock,
    CalendarPlus,
    CalendarX,
    CircleCheck,
    CircleX,
    ConciergeBell,
    Gauge,
    Globe,
    IdCard,
    LifeBuoy,
    ListChecks,
    Lock,
    MapPinOff,
    MessagesSquare,
    Moon,
    Receipt,
    Rocket,
    Settings,
    SprayCan,
    Tablet,
    TriangleAlert,
    Undo2,
    Utensils,
    Wallet,
    Waypoints,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

/** Icon names sent by `App\Enums\NotificationType::icon()` and `App\Enums\NotificationFeature::icon()`. */
const icons: Record<string, LucideIcon> = {
    'archive-x': ArchiveX,
    'banknote-x': BanknoteX,
    'bed-double': BedDouble,
    bell: Bell,
    bot: Bot,
    building: Building,
    'calendar-clock': CalendarClock,
    'calendar-plus': CalendarPlus,
    'calendar-x': CalendarX,
    'circle-check': CircleCheck,
    'circle-x': CircleX,
    'concierge-bell': ConciergeBell,
    gauge: Gauge,
    globe: Globe,
    'id-card': IdCard,
    'life-buoy': LifeBuoy,
    'list-checks': ListChecks,
    lock: Lock,
    'map-pin-off': MapPinOff,
    'messages-square': MessagesSquare,
    moon: Moon,
    receipt: Receipt,
    rocket: Rocket,
    settings: Settings,
    'spray-can': SprayCan,
    tablet: Tablet,
    'triangle-alert': TriangleAlert,
    'undo-2': Undo2,
    utensils: Utensils,
    wallet: Wallet,
    waypoints: Waypoints,
};

/** A notification type or feature icon by its Lucide name; a bell when the name is unknown. */
export function NotificationIcon({
    name,
    className,
}: {
    name: string;
    className?: string;
}) {
    const Icon = icons[name] ?? Bell;

    return <Icon aria-hidden className={className} />;
}
