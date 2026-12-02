<?php

namespace App\Services\OwnerStatements;

use App\Models\OwnerStatement;
use Barryvdh\DomPDF\Facade\Pdf;

class OwnerStatementPdf
{
    public function render(OwnerStatement $statement): string
    {
        return Pdf::loadView('pdf.owner-statement', [
            'snapshot' => $statement->snapshot,
            'issuedOn' => $statement->issued_at->translatedFormat('j F Y'),
        ])->setOptions(['enable_remote' => false, 'enable_php' => false, 'enable_javascript' => false])->setPaper('a4')->output();
    }
}
