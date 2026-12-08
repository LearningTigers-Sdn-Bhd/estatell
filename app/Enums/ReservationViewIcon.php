<?php

namespace App\Enums;

/**
 * The icon of a reservations list view tab. The browser maps each value to its Lucide icon.
 */
enum ReservationViewIcon: string
{
    case CalendarDays = 'calendar-days';
    case LogIn = 'log-in';
    case LogOut = 'log-out';
    case ConciergeBell = 'concierge-bell';
    case Utensils = 'utensils';
}
