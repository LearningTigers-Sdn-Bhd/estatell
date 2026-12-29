<?php

namespace App\Enums;

/**
 * Where an issued invoice comes from, for the Invoice summary report: a closed folio (`folios.invoice_number`) or a
 * trip invoice that covers every folio of a trip (`trips.invoice_number`). Both take their number from the Invoice
 * series of the property.
 */
enum InvoiceKind: string
{
    case Folio = 'folio';
    case Trip = 'trip';

    public function label(): string
    {
        return match ($this) {
            self::Folio => __('Folio'),
            self::Trip => __('Trip'),
        };
    }
}
