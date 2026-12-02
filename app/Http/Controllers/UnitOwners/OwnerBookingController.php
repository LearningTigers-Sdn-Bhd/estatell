<?php

namespace App\Http\Controllers\UnitOwners;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Owner portal: the bookings list. Built by stream S3.
 */
class OwnerBookingController extends Controller
{
    /**
     * Stub from the foundation: the route exists, the stream replaces this method.
     */
    public function index(Request $request): never
    {
        abort(501);
    }
}
