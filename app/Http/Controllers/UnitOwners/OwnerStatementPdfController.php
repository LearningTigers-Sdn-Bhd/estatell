<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Services\OwnerStatements\OwnerStatementPdf;
use App\Services\OwnerStatements\OwnerStatements;
use App\Services\UnitOwners\UnitOwnerScope;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OwnerStatementPdfController extends Controller
{
    public function show(Request $request, Property $property, string $month, OwnerStatementPdf $pdf): Response
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);
        $statement = OwnerStatements::forScope(UnitOwnerScope::forLink($link))->findForMonth($month);
        abort_if($statement === null, 404);

        return response($pdf->render($statement), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="owner-statement-'.$month.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
