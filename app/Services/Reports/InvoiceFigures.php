<?php

namespace App\Services\Reports;

use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Models\FolioLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The amounts of many invoices at once: one grouped query over the folio lines of the folios given. Every line counts,
 * migrated ones included, as on the printed invoice. A payment line with the DIRECT_BILL_PAYMENT code is the city
 * ledger settlement, not a payment. See docs/22-reports/01-core-reports.md#built-invoice-summary.
 */
class InvoiceFigures
{
    /**
     * @param  list<int>  $folioIds  Folios already scoped to the property by the caller.
     * @return array<int, InvoiceAmounts> By folio id. A folio with no line is left out.
     */
    public function forFolios(array $folioIds): array
    {
        if ($folioIds === []) {
            return [];
        }

        $payment = TransactionKind::Payment->value;
        $directBill = SystemTransactionCode::DirectBillPayment->value;

        $rows = FolioLine::query()
            ->leftJoin('transaction_codes', 'transaction_codes.id', '=', 'folio_lines.transaction_code_id')
            ->whereIn('folio_lines.folio_id', $folioIds)
            ->groupBy('folio_lines.folio_id')
            ->selectRaw(
                'folio_lines.folio_id AS folio_id,'
                .' COALESCE(SUM(CASE WHEN folio_lines.kind IN (?, ?) THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS charges,'
                .' COALESCE(SUM(CASE WHEN folio_lines.kind = ? THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS tax,'
                .' COALESCE(-SUM(CASE WHEN folio_lines.kind = ? AND transaction_codes.system_key IS DISTINCT FROM ? THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS paid,'
                .' COALESCE(-SUM(CASE WHEN folio_lines.kind = ? AND transaction_codes.system_key = ? THEN folio_lines.amount ELSE 0 END), 0)::numeric(14, 2) AS city_ledger,'
                .' COALESCE(SUM(folio_lines.amount), 0)::numeric(14, 2) AS balance',
                [TransactionKind::Charge->value, TransactionKind::Adjustment->value, TransactionKind::Tax->value, $payment, $directBill, $payment, $directBill],
            )
            ->get();

        $amounts = [];

        foreach ($rows as $row) {
            $amounts[(int) $row->getAttribute('folio_id')] = new InvoiceAmounts(
                charges: $this->money($row->getAttribute('charges')),
                tax: $this->money($row->getAttribute('tax')),
                paid: $this->money($row->getAttribute('paid')),
                cityLedger: $this->money($row->getAttribute('city_ledger')),
                balance: $this->money($row->getAttribute('balance')),
            );
        }

        return $amounts;
    }

    private function money(mixed $value): BigDecimal
    {
        return BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }
}
