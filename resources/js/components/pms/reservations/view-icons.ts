import {
    BedDouble,
    Briefcase,
    CalendarDays,
    Clock,
    ConciergeBell,
    Flag,
    LogIn,
    LogOut,
    Star,
    Tag,
    Users,
    Utensils,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

/** The Lucide icon of each saved view icon (`ReservationViewIcon`). */
export const viewIcons: Record<App.Enums.ReservationViewIcon, LucideIcon> = {
    'calendar-days': CalendarDays,
    'log-in': LogIn,
    'log-out': LogOut,
    'concierge-bell': ConciergeBell,
    utensils: Utensils,
    star: Star,
    users: Users,
    briefcase: Briefcase,
    clock: Clock,
    'bed-double': BedDouble,
    wallet: Wallet,
    tag: Tag,
    flag: Flag,
};
