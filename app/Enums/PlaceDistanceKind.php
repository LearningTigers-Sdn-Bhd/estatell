<?php

namespace App\Enums;

/**
 * How the distance shown for a nearby place was measured. Walk and Road come from Geoapify, so they need its credit line.
 */
enum PlaceDistanceKind: string
{
    case Walk = 'walk';
    case Road = 'road';
    case StraightLine = 'straight_line';
}
