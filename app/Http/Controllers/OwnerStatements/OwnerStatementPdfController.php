<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwner;

class OwnerStatementPdfController extends Controller
{
    public function show(Property $property, UnitOwner $unitOwner, string $month): never
    {
        abort(501);
    }
}
