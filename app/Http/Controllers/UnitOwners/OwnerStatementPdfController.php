<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use App\Models\Property;

class OwnerStatementPdfController extends Controller
{
    public function show(Property $property, string $month): never
    {
        abort(501);
    }
}
