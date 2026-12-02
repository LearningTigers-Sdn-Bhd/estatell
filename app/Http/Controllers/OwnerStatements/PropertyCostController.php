<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\PropertyCost;

class PropertyCostController extends Controller
{
    public function index(Property $property): never
    {
        abort(501);
    }

    public function store(Property $property): never
    {
        abort(501);
    }

    public function update(Property $property, PropertyCost $propertyCost): never
    {
        abort(501);
    }

    public function stop(Property $property, PropertyCost $propertyCost): never
    {
        abort(501);
    }

    public function destroy(Property $property, PropertyCost $propertyCost): never
    {
        abort(501);
    }
}
