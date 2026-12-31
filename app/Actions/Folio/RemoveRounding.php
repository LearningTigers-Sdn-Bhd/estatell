<?php

namespace App\Actions\Folio;

use App\Enums\FolioStatus;
use App\Enums\SystemTransactionCode;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\User;
use App\Services\Accounting\MissingAccount;
use App\Services\Folio\FolioOwner;
use App\Services\Folio\FolioPostability;
use App\Services\NightAudit\CurrentBusinessDate;
use Illuminate\Support\Facades\DB;

class RemoveRounding
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private FolioPostability $folioPostability,
        private MissingAccount $missingAccount,
        private ReverseLine $reverseLine,
        private CloseSettledUnitFolio $closeSettledUnitFolio,
    ) {}

    /**
     * Reverse a rounding line, so the folio can take another one. The folio row is locked first, and every check runs
     * before the write, so a refusal writes and logs nothing. A rounding of an earlier day needs an account for its code,
     * like posting one; one posted today nets to zero in today's journal, so it can always go. Permissions are checked by the route. See
     * docs/13-folio/10-rounding.md.
     */
    public function __invoke(User $actor, FolioLine $roundingLine): PostingResult
    {
        return DB::transaction(function () use ($actor, $roundingLine): PostingResult {
            $current = FolioLine::query()->findOrFail($roundingLine->id);
            $folio = Folio::query()->lockForUpdate()->findOrFail($current->folio_id);
            $businessDate = $this->currentBusinessDate->date($folio->property);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            if ($current->transactionCode->system_key !== SystemTransactionCode::Rounding->value || $current->reversal_of_id !== null) {
                return PostingResult::refused(PostingResult::REFUSAL_NOT_A_ROUNDING);
            }

            if ($current->reversal()->exists()) {
                return PostingResult::refused(PostingResult::REFUSAL_ALREADY_REVERSED);
            }

            if ($folio->status !== FolioStatus::Open) {
                return PostingResult::refused((string) $this->folioPostability->refusalFor($folio));
            }

            if ($current->posting_date->toDateString() !== $businessDate->toDateString() && $this->missingAccount->for($folio->property, $current->transactionCode)) {
                return PostingResult::refused(PostingResult::REFUSAL_ROUNDING_NOT_MAPPED);
            }

            $lines = $this->reverseLine->post($actor, $current, $businessDate->toDateString(), null);

            activity()
                ->performedOn(app(FolioOwner::class)->of($folio))
                ->causedBy($actor)
                ->event('folio.rounding_removed')
                ->withProperties([
                    'property_id' => $folio->property_id,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $current->id,
                    'reversal_line_id' => $lines[0]->id,
                    'amount' => $lines[0]->amount,
                    'posting_date' => $businessDate->toDateString(),
                ])
                ->log('Rounding removed from folio');

            ($this->closeSettledUnitFolio)($actor, $folio);

            return PostingResult::posted($lines);
        });
    }
}
