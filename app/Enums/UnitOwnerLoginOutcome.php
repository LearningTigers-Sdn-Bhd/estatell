<?php

namespace App\Enums;

/**
 * What saving a unit owner's portal login email did. See docs/36-unit-owners/03-staff-pages.md#portal-login-rules.
 */
enum UnitOwnerLoginOutcome: string
{
    case Unchanged = 'unchanged';
    case Removed = 'removed';
    case Created = 'created';
    case Invited = 'invited';
    case Refused = 'refused';
}
