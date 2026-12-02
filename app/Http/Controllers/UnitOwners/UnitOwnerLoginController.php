<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Staff: the portal login of a unit owner. Built by stream S1.
 */
class UnitOwnerLoginController extends Controller
{
    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function resend(Request $request): never
    {
        abort(501);
    }

    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function reset(Request $request): never
    {
        abort(501);
    }

    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function message(Request $request): never
    {
        abort(501);
    }
}
