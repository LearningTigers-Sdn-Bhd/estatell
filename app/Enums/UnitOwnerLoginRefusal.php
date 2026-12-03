<?php

namespace App\Enums;

/**
 * Why a portal login email cannot be set on a unit owner. The messages never name another property or owner.
 */
enum UnitOwnerLoginRefusal: string
{
    case OtherKindOfAccount = 'other_kind_of_account';
    case TakenByOtherOwner = 'taken_by_other_owner';
    case NotAvailable = 'not_available';
    case OwnerArchived = 'owner_archived';

    public function message(): string
    {
        return match ($this) {
            self::OtherKindOfAccount => __('This email belongs to another kind of estatell account.'),
            self::TakenByOtherOwner => __('This email is already the portal login of another unit owner here.'),
            self::NotAvailable => __('This login is not available.'),
            self::OwnerArchived => __('Restore the unit owner before you change their login.'),
        };
    }
}
