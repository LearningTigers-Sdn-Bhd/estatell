<?php

namespace App\Services\Folio;

use App\Enums\SystemTransactionCode;
use App\Models\Folio;
use App\Models\FolioLine;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

/**
 * The rounding of a folio: a signed amount of a few sen with the system Rounding code, that is not a payment and not a
 * discount. A folio has at most one that is not removed. It only reads. See docs/13-folio/10-rounding.md.
 */
class FolioRounding
{
    /** The most a rounding may add or take off. */
    public const string LIMIT = '0.05';

    /**
     * The signed amount with two decimals, or null when it is not an amount from -0.05 to 0.05, or is 0.
     */
    public function amount(string $entered): ?string
    {
        $clean = trim($entered);

        if (preg_match('/^-?\d+(\.\d{1,2})?$/', $clean) !== 1) {
            return null;
        }

        $amount = BigDecimal::of($clean)->toScale(2);

        return $amount->isZero() || $amount->abs()->isGreaterThan(self::LIMIT) ? null : (string) $amount;
    }

    /**
     * The folio's rounding line that was not removed.
     */
    public function live(Folio $folio): ?FolioLine
    {
        return $this->lines($folio)->whereDoesntHave('reversal')->first();
    }

    /**
     * Every rounding line posted on the folio, also the removed ones, without their reversals.
     *
     * @return Builder<FolioLine>
     */
    public function lines(Folio $folio): Builder
    {
        return FolioLine::query()
            ->where('folio_id', $folio->id)
            ->whereNull('reversal_of_id')
            ->whereHas('transactionCode', fn (Builder $codes) => $codes->where('system_key', SystemTransactionCode::Rounding->value));
    }
}
