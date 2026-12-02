<?php

namespace App\Services\Property;

use App\Enums\TransactionKind;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentLineOptions;
use App\Services\Folio\DocumentLines;
use App\Services\Folio\DocumentRow;
use Carbon\CarbonImmutable;

/**
 * The sample lines of the sample PDFs on the Booking summary and Invoices pages. They go through the same line grouper
 * as the real documents, so the switches change the sample the way they change a real document.
 */
class SampleDocument
{
    public function __construct(private DocumentLines $documentLines) {}

    public function groups(DocumentLineOptions $options): DocumentLineGroups
    {
        $start = CarbonImmutable::parse('2026-10-12');
        $rows = [];

        foreach ([[1, 'Room 103 · Tan Wei Ming', '250.00', '103', 'Room 103 · Deluxe King'], [2, 'Room 104 · Lee Mei Ling', '230.00', '104', 'Room 104 · Twin']] as [$unitId, $label, $rate, $room, $summary]) {
            foreach (range(0, 2) as $night) {
                $rows[] = new DocumentRow(TransactionKind::Charge, 'Room', $start->addDays($night), 1, $rate, $rate, $unitId, $label, nightly: true, room: $room, unitSummary: $summary);
            }
        }

        $rows[] = new DocumentRow(TransactionKind::Charge, 'Island hopping trip', $start->addDay(), 1, '360.00', '360.00', 1, 'Room 103 · Tan Wei Ming', room: '103', unitSummary: 'Room 103 · Deluxe King');
        $rows[] = new DocumentRow(TransactionKind::Tax, 'Service tax 8%', $start, 1, '144.00', '144.00');
        $rows[] = new DocumentRow(TransactionKind::Tax, 'Tourism tax', $start, 1, '60.00', '60.00');

        return $this->documentLines->group($rows, $options);
    }
}
