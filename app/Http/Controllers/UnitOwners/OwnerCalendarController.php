<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Owner portal: the month calendar. Built by stream S3.
 */
class OwnerCalendarController extends Controller
{
    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function show(Request $request): never
    {
        abort(501);
    }
}
