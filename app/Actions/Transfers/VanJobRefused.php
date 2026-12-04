<?php

namespace App\Actions\Transfers;

use RuntimeException;

/** Rolls back a van job save, and any van or driver it added by name (`SaveVanJob`). The message is the refusal. */
final class VanJobRefused extends RuntimeException {}
