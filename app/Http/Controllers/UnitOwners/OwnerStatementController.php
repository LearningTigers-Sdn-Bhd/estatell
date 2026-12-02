<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use App\Models\Property;

class OwnerStatementController extends Controller
{
    public function index(Property $property): never
    {
        abort(501);
    }

    public function show(Property $property, string $month): never
    {
        abort(501);
    }
}
