<?php

namespace App\Actions\Packages;

use App\Actions\CityLedger\SettleToCityLedger;
use App\Actions\Folio\CloseFolio;
use App\Enums\ArInvoiceStatus;
use App\Enums\DocumentType;
use App\Enums\FolioStatus;
use App\Enums\FolioType;
use App\Enums\PermissionEnum;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Models\ArInvoice;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\TransactionCode;
use App\Models\Trip;
use App\Models\User;
use App\Services\Folio\DateRange;
use App\Services\Folio\FolioBalance;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\NightAudit\NextDocumentNumber;
use App\Services\Packages\TripInvoicing;
use App\Services\Packages\TripLodges;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SettleTripToCityLedger
{
    public function __construct(
        private TripInvoicing $tripInvoicing,
        private TripLodges $tripLodges,
        private FolioBalance $folioBalance,
        private CurrentBusinessDate $currentBusinessDate,
        private CloseFolio $closeFolio,
        private SettleToCityLedger $settleToCityLedger,
        private NextDocumentNumber $nextDocumentNumber,
    ) {}

    /**
     * Bill a whole trip to the agent on one AR invoice from the trip lodge, in one transaction:
     *
     * 1. Each other stay's open Master folio, and each day trip's folio, moves its balance to the lead's open company folio with a pair of Trip
     *    settlement payment lines on each lodge's business date (`-balance` "To {lodge} · {lead}" on it, `+balance`
     *    "{lodge} · {stay} · {dates}" on the lead's folio, one `transfer_group_id`, keys `trip-settlement:{folio id}:{n}:out`
     *    and `:in`), and closes. Revenue and taxes stay at each lodge; each lodge maps the code to an inter-lodge account.
     * 2. Every other open folio of the trip must have a balance of 0, and closes (`trip_folios_open` names the others).
     * 3. The trip takes its invoice number from the trip lodge (kept from an earlier issue) and is marked invoiced.
     * 4. `SettleToCityLedger` settles the lead's folio, now the trip total, to the agent; the AR invoice takes the
     *    trip's number. `trips.ar_invoice_id` points to it.
     *
     * The actor needs `city-ledger.invoice` at the trip lodge and `folio.close` at every other lodge. A refusal writes and
     * logs nothing: a day trip whose tour is not charged yet (`day_trip_uncharged`), and a refusal of a folio step, which rolls back the writes before it. Logs `trip.settled` on the lead.
     * See docs/09-packages/04-cross-property-packages.md#agent-trips.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation): SettleTripResult
    {
        $found = $this->tripInvoicing->tripOf($reservation);

        if ($found === null) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_NOT_IN_TRIP);
        }

        $tripLodge = $found->property()->firstOrFail();

        if (! $this->tripLodges->allows($actor, $property, $tripLodge, PermissionEnum::CityLedgerInvoice)) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_ACCESS_DENIED, lodgeName: $tripLodge->name);
        }

        foreach ($this->tripInvoicing->folios($found)->pluck('property')->unique('id') as $lodge) {
            if ($lodge->id !== $tripLodge->id && ! $this->tripLodges->allows($actor, $property, $lodge, PermissionEnum::FolioClose)) {
                return SettleTripResult::refused(SettleTripResult::REFUSAL_ACCESS_DENIED, lodgeName: $lodge->name);
            }
        }

        try {
            return DB::transaction(fn (): SettleTripResult => $this->settle($actor, $found, $tripLodge));
        } catch (TripSettlementRefused $refused) {
            return $refused->result;
        }
    }

    private function settle(User $actor, Trip $found, Property $tripLodge): SettleTripResult
    {
        $trip = Trip::query()->lockForUpdate()->findOrFail($found->id);

        if ($trip->ar_invoice_id !== null && ArInvoice::query()->whereKey($trip->ar_invoice_id)->where('status', '<>', ArInvoiceStatus::Void)->exists()) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_ALREADY_SETTLED);
        }

        if ($trip->invoiced_at !== null) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_INVOICE_ISSUED);
        }

        $folios = $this->tripInvoicing->folios($trip);
        $uncharged = $this->tripInvoicing->uncharged($folios);

        if ($uncharged !== []) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_DAY_TRIP_UNCHARGED, $uncharged);
        }

        $lead = $folios->first(fn (Folio $folio): bool => $folio->reservation_id === $trip->lead_reservation_id
            && $folio->status === FolioStatus::Open && $folio->payer_company_id !== null);

        if ($lead === null) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_NO_COMPANY_FOLIO);
        }

        $open = $folios->where('status', FolioStatus::Open)->reject(fn (Folio $folio): bool => $folio->id === $lead->id);
        Folio::query()->whereIn('id', [$lead->id, ...$open->modelKeys()])->orderBy('id')->lockForUpdate()->get();
        $moves = [];
        $notZero = [];

        foreach ($open as $folio) {
            $balance = BigDecimal::of($this->folioBalance->forFolio($folio));
            $movesToLead = $folio->type === FolioType::Event || ($folio->type === FolioType::Master && $folio->reservation_id !== $trip->lead_reservation_id);

            if ($movesToLead && $balance->isNegative()) {
                return SettleTripResult::refused(SettleTripResult::REFUSAL_FOLIO_IN_CREDIT, [$this->name($folio)]);
            }

            if ($movesToLead && $balance->isPositive()) {
                $moves[] = [$folio, $balance];
            } elseif (! $balance->isZero()) {
                $notZero[] = $this->name($folio);
            }
        }

        if ($notZero !== []) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_FOLIOS_OPEN, $notZero);
        }

        $leadDate = $this->currentBusinessDate->date($tripLodge);

        if ($leadDate === null) {
            return SettleTripResult::refused(SettleTripResult::REFUSAL_NO_BUSINESS_DATE, lodgeName: $tripLodge->name);
        }

        $leadCode = $this->code($tripLodge->id);
        $leadReference = $trip->leadReservation()->firstOrFail()->reference;

        foreach ($moves as [$folio, $balance]) {
            $date = $this->currentBusinessDate->date($folio->property);

            if ($date === null) {
                return SettleTripResult::refused(SettleTripResult::REFUSAL_NO_BUSINESS_DATE, lodgeName: $folio->property->name);
            }

            $code = $this->code($folio->property_id);
            $units = $folio->event !== null ? collect() : $folio->reservation->units()->get(['arrival_date', 'departure_date']);
            $dates = match (true) {
                $folio->event !== null => ' · '.DateRange::long($folio->event->starts_on, $folio->event->ends_on),
                $units->isEmpty() => '',
                default => ' · '.DateRange::long(CarbonImmutable::parse($units->min('arrival_date')), CarbonImmutable::parse($units->max('departure_date'))),
            };
            $attempt = 1 + FolioLine::query()->where('folio_id', $folio->id)->where('transaction_code_id', $code->id)->whereNull('reversal_of_id')->count();
            $key = 'trip-settlement:'.$folio->id.':'.$attempt;
            $group = (string) Str::uuid();

            $this->line($actor, $folio, $code, __('To :lodge · :reference', ['lodge' => $tripLodge->name, 'reference' => $leadReference]), (string) $balance->negated(), $date->toDateString(), $group, $key.':out');
            $this->line($actor, $lead, $leadCode, $folio->property->name.' · '.($folio->event->number ?? $folio->reservation->reference).$dates, (string) $balance, $leadDate->toDateString(), $group, $key.':in');
        }

        foreach ($open as $folio) {
            $closed = ($this->closeFolio)($actor, $folio);

            if ($closed->isRefused()) {
                throw new TripSettlementRefused(SettleTripResult::refused((string) $closed->refusal, folioName: $this->name($folio), rooms: $closed->rooms));
            }
        }

        $trip->forceFill([
            'invoice_number' => $trip->invoice_number ?? ($this->nextDocumentNumber)($tripLodge, DocumentType::Invoice)->reference,
            'invoiced_at' => now(),
            'invoiced_by' => $actor->id,
        ])->save();

        $settled = ($this->settleToCityLedger)($actor, $lead, $trip->invoice_number);

        if ($settled->isRefused() || $settled->invoice === null) {
            throw new TripSettlementRefused(SettleTripResult::refused((string) $settled->refusal, folioName: $this->name($lead), rooms: $settled->rooms));
        }

        $trip->forceFill(['ar_invoice_id' => $settled->invoice->id])->save();

        activity()
            ->performedOn($trip->leadReservation()->firstOrFail())
            ->causedBy($actor)
            ->event('trip.settled')
            ->withProperties([
                'property_id' => $trip->property_id,
                'trip_id' => $trip->id,
                'ar_invoice_id' => $settled->invoice->id,
                'invoice_number' => $trip->invoice_number,
                'amount' => (string) $settled->invoice->amount,
                'moves' => array_map(fn (array $move): array => ['folio_id' => $move[0]->id, 'amount' => (string) $move[1]], $moves),
            ])
            ->log('Trip settled to City ledger');

        return SettleTripResult::done($settled->invoice);
    }

    private function code(int $propertyId): TransactionCode
    {
        $code = TransactionCode::query()->where('property_id', $propertyId)->where('system_key', SystemTransactionCode::TripSettlement->value)->first();

        if ($code === null) {
            throw new TripSettlementRefused(SettleTripResult::refused(SettleTripResult::REFUSAL_CODE_MISSING, lodgeName: Property::query()->findOrFail($propertyId)->name));
        }

        return $code;
    }

    private function line(User $actor, Folio $folio, TransactionCode $code, string $description, string $amount, string $date, string $group, string $key): void
    {
        $line = new FolioLine([
            'transaction_code_id' => $code->id,
            'kind' => TransactionKind::Payment,
            'description' => $description,
            'quantity' => 1,
            'unit_amount' => $amount,
            'amount' => $amount,
        ]);
        $line->folio_id = $folio->id;
        $line->posting_date = $date;
        $line->service_date = $date;
        $line->transfer_group_id = $group;
        $line->idempotency_key = $key;
        $line->user_id = $actor->id;
        $line->save();
    }

    private function name(Folio $folio): string
    {
        return $folio->property->name.' · '.$folio->number;
    }
}
