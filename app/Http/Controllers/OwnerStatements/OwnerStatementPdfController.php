<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\OwnerStatements\OwnerStatementPdf;
use App\Services\OwnerStatements\OwnerStatementRows;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerStatementPdfController extends Controller
{
    public function show(Property $property, UnitOwner $unitOwner, string $month, OwnerStatementPdf $pdf): StreamedResponse
    {
        $date = OwnerStatementRows::parseMonth($month);
        abort_if($date === null, 404);

        $statement = OwnerStatementRows::latestIssued($property, $unitOwner, $date);
        abort_if($statement === null, 404);

        $contents = $pdf->render($statement);

        return response()->stream(
            static function () use ($contents): void {
                echo $contents;
            },
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="owner-statement-'.$month.'.pdf"',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }
}
