<?php

namespace App\Actions\Folio;

use App\Actions\Events\CompleteEvent;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\DocumentType;
use App\Enums\FolioStatus;
use App\Enums\WebhookEvent;
use App\Events\FolioClosed;
use App\Models\Folio;
use App\Models\User;
use App\Services\Folio\FolioBalance;
use App\Services\Folio\FolioOwner;
use App\Services\Folio\IncomingScheduledCharges;
use App\Services\Folio\InHouseUnits;
use App\Services\NightAudit\NextDocumentNumber;
use App\Services\Packages\TripInvoicing;
use App\Services\Payments\OnlineRefundLedger;
use Illuminate\Support\Facades\DB;

class CloseFolio
{
    public function __construct(
        private FolioBalance $folioBalance,
        private InHouseUnits $inHouseUnits,
        private IncomingScheduledCharges $incomingScheduledCharges,
        private NextDocumentNumber $nextDocumentNumber,
        private OnlineRefundLedger $onlineRefundLedger,
        private TripInvoicing $tripInvoicing,
    ) {}

    /**
     * Close an Open folio with a balance of 0. A Master folio is refused while a unit is CheckedIn (`units_in_house`,
     * naming the rooms), before the balance check. Any folio is refused while a live unit still routes unposted
     * Scheduled rows to it (`folio_receives_scheduled_charges`, naming the rooms and dates), or the next night audit
     * would fail those nights. A folio with an online refund waiting on Curlec is refused (`online_refund_pending`), because
     * the webhook must still post on it. The folio row is locked first, and every check runs before the first
     * write, so a refusal writes and logs nothing. Closing changes the status and assigns `invoice_number` once: a
     * folio that was reopened keeps its number. `$issueInvoiceNumber` false (only `CreateOldStay` passes it) closes
     * an empty folio without using a number of the invoice sequence; a later close with lines issues one. A folio of a
     * reservation in a trip with another stay closes without a number too: the one trip invoice covers it (`TripInvoicing`). Ledger lines are never touched. Closing an event folio completes its Confirmed event (`CompleteEvent`). Raises `FolioClosed` (e-invoicing listens). Permissions are checked by the route.
     * See docs/13-folio/01-folios-and-lines.md.
     */
    public function __invoke(?User $actor, Folio $folio, bool $issueInvoiceNumber = true): FolioStatusResult
    {
        return DB::transaction(function () use ($actor, $folio, $issueInvoiceNumber): FolioStatusResult {
            $current = Folio::query()->lockForUpdate()->findOrFail($folio->id);

            if (! $current->status->canTransitionTo(FolioStatus::Closed)) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_NOT_OPEN);
            }

            $rooms = $this->inHouseUnits->roomsFor($current);

            if ($rooms !== []) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_UNITS_IN_HOUSE, $rooms);
            }

            $incoming = $this->incomingScheduledCharges->for($current);

            if ($incoming !== []) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES, $incoming);
            }

            if ($this->onlineRefundLedger->pendingOnFolio($current)->isPositive()) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_ONLINE_REFUND_PENDING);
            }

            if ($this->folioBalance->forFolio($current) !== '0.00') {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_BALANCE_NOT_ZERO);
            }

            $current->forceFill([
                'status' => FolioStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $actor?->id,
                'invoice_number' => $current->invoice_number ?? ($issueInvoiceNumber && ! $this->tripInvoicing->closesWithoutNumber($current) ? ($this->nextDocumentNumber)($current->property, DocumentType::Invoice)->reference : null),
            ])->save();

            app(CompleteEvent::class)($current);

            activity()
                ->performedOn(app(FolioOwner::class)->of($current))
                ->causedBy($actor)
                ->event('folio.closed')
                ->withProperties([
                    'property_id' => $current->property_id,
                    'folio_id' => $current->id,
                    'invoice_number' => $current->invoice_number,
                ])
                ->log('Folio closed');

            FolioClosed::dispatch($current->property_id, $current->id, $actor?->id);

            app(TriggerWebhook::class)(WebhookEvent::FolioClosed, $current->property_id, Folio::class, $current->id);

            return FolioStatusResult::done($current);
        });
    }
}
