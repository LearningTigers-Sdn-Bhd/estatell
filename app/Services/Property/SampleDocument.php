<?php

namespace App\Services\Property;

use App\Data\Property\PrintTaxData;
use App\Data\Property\PropertyProfileData;
use App\Enums\PdfFont;
use App\Enums\TransactionKind;
use App\Models\Property;
use App\Models\Tax;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentLineOptions;
use App\Services\Folio\DocumentLines;
use App\Services\Folio\DocumentRow;
use App\Services\Folio\DocumentRowSource;
use App\Services\Folio\DocumentRowTax;
use Brick\Money\Currency;
use Carbon\CarbonImmutable;

/**
 * The sample lines of the sample PDFs on the Booking summary and Invoices pages, and the values their browser previews (and the confirmation letter preview) draw. The lines go through the same line grouper
 * as the real documents, so the switches change the sample the way they change a real document.
 */
class SampleDocument
{
    private const string TOTAL = '2004.00';

    public function __construct(private DocumentLines $documentLines, private AmountInWords $amountInWords) {}

    /**
     * What the browser preview draws around the lines: the letterhead values, the fonts and the currency.
     *
     * @return array{profile: PropertyProfileData, taxes: list<PrintTaxData>, fonts: list<array{value: string, label: string, headingFamily: string, bodyFamily: string}>, currency: string, totalInWords: string}
     */
    public function previewProps(Property $property): array
    {
        $currency = $property->settings->currency ?? Currency::of('MYR');

        return [
            'profile' => PropertyProfileData::fromModel($property),
            'taxes' => array_values($property->taxes()
                ->orderByDesc('enabled')->orderBy('name')->orderBy('id')
                ->get()
                ->map(fn (Tax $tax): PrintTaxData => PrintTaxData::fromModel($tax))
                ->all()),
            'fonts' => PdfFont::options(),
            'currency' => $currency->getCurrencyCode(),
            'totalInWords' => $this->amountInWords->for(self::TOTAL, $currency),
        ];
    }

    public function groups(DocumentLineOptions $options): DocumentLineGroups
    {
        $start = CarbonImmutable::parse('2026-10-12');
        $charges = [];

        foreach ([[1, 'Room 103 · Tan Wei Ming', '250.00', '20.00', '103', 'Room 103 · Deluxe King'], [2, 'Room 104 · Lee Mei Ling', '230.00', '18.40', '104', 'Room 104 · Twin']] as [$unitId, $label, $rate, $tax, $room, $summary]) {
            foreach (range(0, 2) as $night) {
                $charges[] = [new DocumentRow(TransactionKind::Charge, 'Room', $start->addDays($night), 1, $rate, $rate, $unitId, $label, nightly: true, room: $room, unitSummary: $summary, source: new DocumentRowSource('charge:'.count($charges))), $tax];
            }
        }

        $charges[] = [new DocumentRow(TransactionKind::Charge, 'Island hopping trip', $start->addDay(), 1, '360.00', '360.00', 1, 'Room 103 · Tan Wei Ming', room: '103', unitSummary: 'Room 103 · Deluxe King', source: new DocumentRowSource('charge:'.count($charges))), '28.80'];
        $serviceTax = new DocumentRowTax(1, 'SST', '8.00');
        $rows = [
            ...array_column($charges, 0),
            ...array_map(fn (int $index): DocumentRow => new DocumentRow(TransactionKind::Tax, 'Service tax 8%', $start, 1, $charges[$index][1], $charges[$index][1], source: new DocumentRowSource('tax:'.$index, 'charge:'.$index), tax: $serviceTax), array_keys($charges)),
            new DocumentRow(TransactionKind::Tax, 'Tourism tax', $start, 1, '60.00', '60.00'),
        ];

        return $this->documentLines->group($rows, $options);
    }
}
