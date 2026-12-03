<?php

namespace App\Services\OwnerStatements;

use App\Models\OwnerStatement;
use App\Services\Property\PrintedPdf;

/** Renders an issued statement on the shared PDF layout, so Chinese owner names print like the invoices do. */
class OwnerStatementPdf
{
    public function __construct(private readonly PrintedPdf $printedPdf) {}

    public function render(OwnerStatement $statement): string
    {
        return $this->printedPdf->make($statement->property, 'pdf.owner-statement', [
            'snapshot' => $statement->snapshot,
            'issuedOn' => $statement->issued_at->translatedFormat('j F Y'),
        ])
            ->setOption('enable_remote', false)
            ->setOption('enable_php', false)
            ->setOption('enable_javascript', false)
            ->output();
    }
}
