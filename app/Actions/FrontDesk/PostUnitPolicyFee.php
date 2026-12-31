<?php

namespace App\Actions\FrontDesk;

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostFolioCharge;
use App\Actions\Folio\PostingResult;
use App\Enums\FolioStatus;
use App\Enums\TransactionKind;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use App\Models\RoomRevenuePolicy;
use App\Models\User;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\PolicyFeeQuotes;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

class PostUnitPolicyFee
{
    public function __construct(
        private FolioRouter $folioRouter,
        private CreateFolio $createFolio,
        private PostFolioCharge $postFolioCharge,
        private PolicyFeeQuotes $policyFeeQuotes,
    ) {}

    /**
     * Post the fee of a cancellation or no-show policy on the unit, then one Tax child line for each tax component.
     * `PostCharge` cannot do this, because it refuses a unit that is not CheckedIn or CheckedOut. The caller holds
     * the unit row lock and runs this inside its transaction, before any other write. Every check runs before the
     * first write, so a refusal writes nothing. The folio comes from `FolioRouter`, and a unit with no folio gets its
     * own (`CreateFolio`). The key is `{$keyPrefix}:{unit id}:{n}`, where n counts the fees of that kind the unit
     * already has, so a unit cancelled again after a reinstate is charged again. A fee for one night passes its own
     * `$idempotencyKey` and `$serviceDate` (`ChargeNoShowNights`). A zero fee posts nothing.
     * A package that splits its fees posts one more charge for each price part, keyed `{key}:part:{booked part id}`.
     * See docs/18-front-desk/01-check-in-and-check-out.md and docs/13-folio/02-posting-charges.md.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, RoomRevenuePolicy $policy, Money $fee, string $description, string $keyPrefix, string $postingDate, ?string $idempotencyKey = null, ?string $serviceDate = null): PostingResult
    {
        $property = $unit->property;
        $code = $property->transactionCodes()->where('system_key', $policy->code->value)->where('active', true)->first();

        if ($code === null || $code->kind !== TransactionKind::Charge) {
            return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        $folio = $this->folioRouter->targetFor($unit, $code);

        if ($folio !== null && $folio->status !== FolioStatus::Open) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $quote = $this->policyFeeQuotes->for($unit, $code, $fee);

        if (! $quote->isCalculated()) {
            return PostingResult::refused((string) $quote->refusalReason);
        }

        $folio ??= ($this->createFolio)($unit->reservation, $unit);
        $key = $idempotencyKey ?? $keyPrefix.':'.$unit->id.':'.(FolioLine::query()->where('idempotency_key', 'like', $keyPrefix.':'.$unit->id.':%')->whereNull('parent_line_id')->distinct()->count(DB::raw("split_part(idempotency_key, ':part:', 1)")) + 1);

        $lines = $quote->own === null || $quote->ownTax === null ? [] : ($this->postFolioCharge)($actor, $folio, $code, $description, 1, $quote->own, $quote->ownTax, $key, $postingDate, $unit, serviceDate: $serviceDate);

        foreach ($quote->parts as ['part' => $part, 'amount' => $amount, 'tax' => $tax]) {
            $lines = [...$lines, ...($this->postFolioCharge)($actor, $folio, $part->chargeItem->transactionCode, $description.' · '.$part->name, 1, $amount, $tax, $key.':part:'.$part->id, $postingDate, $unit, serviceDate: $serviceDate)];
        }

        return PostingResult::posted($lines);
    }
}
