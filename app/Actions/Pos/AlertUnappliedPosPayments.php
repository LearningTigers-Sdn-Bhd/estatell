<?php

namespace App\Actions\Pos;

use App\Enums\PermissionEnum;
use App\Models\PosOrder;
use App\Notifications\PosPaymentUnapplied;
use App\Services\Notifications\MailActorResolver;
use App\Services\Pos\PosStaffRecipients;
use App\Services\Pos\UnappliedPosPayments;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;

/**
 * Tell the property's staff who can refund, and the platform admins, about money taken for this check that no bill used.
 * Call it once, at the moment the money becomes unapplied, naming the kind (and the row, when only one is new), so money
 * already reported is not reported again. Does nothing when there is none.
 */
class AlertUnappliedPosPayments
{
    public function __construct(private UnappliedPosPayments $unapplied, private PosStaffRecipients $recipients) {}

    public function __invoke(PosOrder $order, string $type, ?int $id = null): void
    {
        $property = $order->property;
        $rows = array_filter($this->unapplied->for($property, $order->id), fn (array $row): bool => $row['type'] === $type && ($id === null || $row['id'] === $id));

        if ($rows === []) {
            return;
        }

        $recipients = $this->recipients->holding($property, PermissionEnum::PosRefund);

        Context::scope(function () use ($recipients, $property, $rows): void {
            foreach ($rows as $row) {
                Notification::send($recipients, new PosPaymentUnapplied($property->code, $property->name, $row['outletName'], $row['amount'], $row['reference']));
            }
        }, hidden: [MailActorResolver::PROPERTY_CONTEXT_KEY => $property->id]);
    }
}
