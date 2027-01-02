<?php

namespace App\Enums;

/** Where one line of a package's stay price comes from, so its price parts are read from the same place. */
enum PackagePriceSource: string
{
    /** The price row's own amount: an adult, a bed, a room, or a child who pays the adult price. */
    case RowPrice = 'row_price';
    case Child = 'child';
    case SingleSupplement = 'single_supplement';
    case BedSupplement = 'bed_supplement';
    /** An extra guest of a package charged per room. */
    case ExtraGuest = 'extra_guest';
}
