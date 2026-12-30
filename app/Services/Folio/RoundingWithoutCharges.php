<?php

namespace App\Services\Folio;

use App\Enums\FolioStatus;
use App\Enums\TransactionKind;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Services\Accounting\MissingAccount;
use App\Services\NightAudit\CurrentBusinessDate;
use Illuminate\Database\Eloquent\Collection;

/**
 * The roundings a cancel or no-show takes off a folio: those on an Open folio with no charge, adjustment or tax left to
 * round. The refund preview (`CancelledUnitRefund`) reads the same list, so it shows what the cancel gives back. A
 * rounding of an earlier day whose code has no account stays for staff, because its reversal would stop the daily
 * journal. It only reads. See docs/13-folio/10-rounding.md#cancel-and-no-show.
 */
class RoundingWithoutCharges
{
    public function __construct(
        private FolioRounding $folioRounding,
        private CurrentBusinessDate $currentBusinessDate,
        private MissingAccount $missingAccount,
    ) {}

    /**
     * @return Collection<int, FolioLine>
     */
    public function lines(Folio $folio): Collection
    {
        $roundings = $folio->status === FolioStatus::Open
            ? $this->folioRounding->lines($folio)->whereDoesntHave('reversal')->with('transactionCode')->orderBy('id')->get()
            : new Collection;

        if ($roundings->isEmpty() || $this->hasCharge($folio, $roundings)) {
            return new Collection;
        }

        $today = $this->currentBusinessDate->date($folio->property)?->toDateString();

        return $roundings
            ->filter(fn (FolioLine $line): bool => $today !== null
                && ($line->posting_date->toDateString() === $today || ! $this->missingAccount->for($folio->property, $line->transactionCode)))
            ->values();
    }

    /**
     * @param  Collection<int, FolioLine>  $roundings
     */
    private function hasCharge(Folio $folio, Collection $roundings): bool
    {
        return FolioLine::query()
            ->where('folio_id', $folio->id)
            ->where('kind', '!=', TransactionKind::Payment)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->whereKeyNot($roundings->modelKeys())
            ->exists();
    }
}
