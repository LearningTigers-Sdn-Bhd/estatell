<?php

namespace App\Services\Rates;

use RuntimeException;

/**
 * The holiday feed did not answer, or answered with something that cannot be trusted.
 */
class HolidayFeedFailed extends RuntimeException {}
