<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Owner portal: home and property dashboard. Built by stream S2. See docs/36-unit-owners/04-owner-portal.md.
 */
class OwnerController extends Controller
{
    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function index(Request $request): never
    {
        abort(501);
    }

    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function show(Request $request): never
    {
        abort(501);
    }
}
