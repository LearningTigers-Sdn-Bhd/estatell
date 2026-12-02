<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwner;

class OwnerStatementController extends Controller
{
    public function index(Property $property): never
    {
        abort(501);
    }

    public function show(Property $property, UnitOwner $unitOwner, string $month): never
    {
        abort(501);
    }

    public function issue(Property $property, UnitOwner $unitOwner, string $month): never
    {
        abort(501);
    }

    public function issueAll(Property $property, string $month): never
    {
        abort(501);
    }
}
