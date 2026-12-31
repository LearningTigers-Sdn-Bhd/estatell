<?php

namespace App\Actions\Folio;

use App\Enums\FolioStatus;
use App\Enums\SystemTransactionCode;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\TransactionCode;
use App\Models\User;
use App\Services\Accounting\MissingAccount;
use App\Services\Folio\FolioOwner;
use App\Services\Folio\FolioPostability;
use App\Services\Folio\FolioRounding;
use App\Services\NightAudit\CurrentBusinessDate;
use Illuminate\Support\Facades\DB;

class PostRounding
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private FolioPostability $folioPostability,
        private FolioRounding $folioRounding,
        private MissingAccount $missingAccount,
        private CloseSettledUnitFolio $closeSettledUnitFolio,
    ) {}

    /**
     * Post a rounding of up to 0.05 on an Open folio with the system Rounding code and no tax. A negative amount lowers
     * the balance. The folio may still wait for its charges. The folio row is locked first, so a second click finds the
     * first rounding, and the unique ledger key is the second guard. Every check runs before the write, so a refusal
     * writes and logs nothing. Permissions are checked by the route. See docs/13-folio/10-rounding.md.
     */
    public function __invoke(User $actor, Folio $folio, string $amount): PostingResult
    {
        return DB::transaction(function () use ($actor, $folio, $amount): PostingResult {
            $locked = Folio::query()->lockForUpdate()->findOrFail($folio->id);
            $businessDate = $this->currentBusinessDate->date($locked->property);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            if ($locked->status !== FolioStatus::Open) {
                return PostingResult::refused((string) $this->folioPostability->refusalFor($locked));
            }

            $value = $this->folioRounding->amount($amount);

            if ($value === null) {
                return PostingResult::refused(PostingResult::REFUSAL_ROUNDING_AMOUNT_INVALID);
            }

            if ($this->folioRounding->live($locked) !== null) {
                return PostingResult::refused(PostingResult::REFUSAL_ROUNDING_EXISTS);
            }

            $code = TransactionCode::query()
                ->where('property_id', $locked->property_id)
                ->where('system_key', SystemTransactionCode::Rounding->value)
                ->firstOrFail();

            if ($this->missingAccount->for($locked->property, $code)) {
                return PostingResult::refused(PostingResult::REFUSAL_ROUNDING_NOT_MAPPED);
            }

            $date = $businessDate->toDateString();
            $line = new FolioLine([
                'transaction_code_id' => $code->id,
                'kind' => $code->kind,
                'description' => $code->name,
                'quantity' => 1,
                'unit_amount' => $value,
                'amount' => $value,
            ]);
            $line->folio_id = $locked->id;
            $line->posting_date = $date;
            $line->service_date = $date;
            $line->idempotency_key = FolioRounding::KEY_PREFIX.$locked->id.':'.($this->folioRounding->lines($locked)->count() + 1);
            $line->user_id = $actor->id;
            $line->save();

            activity()
                ->performedOn(app(FolioOwner::class)->of($locked))
                ->causedBy($actor)
                ->event('folio.rounding_posted')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'folio_id' => $locked->id,
                    'folio_line_id' => $line->id,
                    'amount' => $value,
                    'posting_date' => $date,
                ])
                ->log('Rounding posted to folio');

            ($this->closeSettledUnitFolio)($actor, $locked);

            return PostingResult::posted([$line->refresh()]);
        });
    }
}
