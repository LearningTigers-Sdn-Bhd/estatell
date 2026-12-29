<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Property\ChangeDocumentPrefix;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateDocumentPrefixRequest;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class PropertyDocumentPrefixController extends Controller
{
    /**
     * Change the prefix that starts the property's new document numbers.
     */
    public function update(UpdateDocumentPrefixRequest $request, Property $property, ChangeDocumentPrefix $changeDocumentPrefix): RedirectResponse
    {
        $prefix = $request->documentPrefix();

        Inertia::flash('toast', $changeDocumentPrefix($request->user(), $property, $prefix)
            ? ['type' => 'success', 'message' => __('Document prefix set to :prefix.', ['prefix' => $prefix])]
            : ['type' => 'error', 'message' => __('This prefix is already taken.')]);

        return back(fallback: route('admin.properties.show', $property));
    }
}
