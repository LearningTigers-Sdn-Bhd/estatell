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
    HandCoins,
    IdCard,
    LifeBuoy,
    ListChecks,
    LogIn,
    LogOut,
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
    UserCheck,
    UserPlus,
    Utensils,
    Wallet,
    Waypoints,
    Wrench,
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
    'hand-coins': HandCoins,
    'id-card': IdCard,
    'life-buoy': LifeBuoy,
    'list-checks': ListChecks,
    'log-in': LogIn,
    'log-out': LogOut,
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
    'user-check': UserCheck,
    'user-plus': UserPlus,
    utensils: Utensils,
    wallet: Wallet,
    waypoints: Waypoints,
    wrench: Wrench,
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
