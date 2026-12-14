<?php

namespace App\Actions\Concierge;

use RuntimeException;

/**
 * A part of a stay payment was refused, so `RecordStayPayment` takes back the parts it posted. Never leaves the Action.
 */
final class StayPaymentNotPosted extends RuntimeException {}
