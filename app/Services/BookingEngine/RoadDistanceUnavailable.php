<?php

namespace App\Services\BookingEngine;

use RuntimeException;

/**
 * Geoapify did not answer a road distance request, or refused it. Asking again later can work. The message never holds
 * the request URL, because the URL holds the API key.
 */
class RoadDistanceUnavailable extends RuntimeException {}
