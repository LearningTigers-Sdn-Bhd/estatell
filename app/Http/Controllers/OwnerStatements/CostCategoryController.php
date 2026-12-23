<?php

namespace App\Http\Controllers\OwnerStatements;

use App\Actions\OwnerStatements\CreateCostCategory;
use App\Actions\OwnerStatements\DeleteCostCategory;
use App\Actions\OwnerStatements\RenameCostCategory;
use App\Actions\OwnerStatements\SetBuiltInCostCategory;
use App\Enums\PropertyCostCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerStatements\BuiltInCostCategoryRequest;
use App\Http\Requests\OwnerStatements\CostCategoryRequest;
use App\Models\CustomCostCategory;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The cost categories of a property, on Owners › Configuration. See docs/37-owner-statements/04-staff-pages.md. */
class CostCategoryController extends Controller
{
    public function store(CostCategoryRequest $request, Property $property, CreateCostCategory $create): RedirectResponse
    {
        return $this->result($property, $create($request->user(), $property, $request->name()), __('Cost category added.'));
    }

    public function update(CostCategoryRequest $request, Property $property, CustomCostCategory $customCostCategory, RenameCostCategory $rename): RedirectResponse
    {
        return $this->result($property, $rename($request->user(), $property, $customCostCategory, $request->name()), __('Cost category renamed.'));
    }

    public function destroy(Request $request, Property $property, CustomCostCategory $customCostCategory, DeleteCostCategory $delete): RedirectResponse
    {
        $refusal = $delete($request->user(), $property, $customCostCategory);

        if ($refusal !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $refusal]);
        }

        return $this->result($property, $refusal, __('Cost category deleted.'));
    }

    public function builtIn(BuiltInCostCategoryRequest $request, Property $property, PropertyCostCategory $category, SetBuiltInCostCategory $set): RedirectResponse
    {
        $active = $request->boolean('active');
        $set($request->user(), $property, $category, $active);

        return $this->result($property, null, $active
            ? __(':name is on.', ['name' => $category->label()])
            : __(':name is off.', ['name' => $category->label()]));
    }

    private function result(Property $property, ?string $refusal, string $success): RedirectResponse
    {
        $redirect = to_route('settings.unit-owners.configuration', ['property' => $property]);

        if ($refusal !== null) {
            return $redirect->withErrors(['name' => $refusal]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $success]);

        return $redirect;
    }
}
