<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Owner portal: accept or decline a Pending link. Built by stream S2.
 */
class OwnerLinkController extends Controller
{
    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function accept(Request $request): never
    {
        abort(501);
    }

    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function decline(Request $request): never
    {
        abort(501);
    }
}
