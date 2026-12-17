<?php

namespace App\Services\Reservations;

use App\Services\Folio\DocumentLineRow;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\SimpleExcel\SimpleExcelWriter;

/**
 * The booking summary as one Excel sheet, for finance to reuse the figures. It writes the same `BookingSummaryDocument`
 * the PDF prints, so the two always match: the header, the info strip, the charges, the taxes and total, the payments
 * and the balance due. Amounts are number cells; a payment is negative, as in the ledger. Text never becomes a formula.
 * The tables are outlined like the Lined PDF, with grey headings and a strong rule over Total and Balance due, and
 * each column is as wide as its longest table text. See docs/12-reservations/08-booking-summary.md#excel-layout.
 */
class BookingSummarySpreadsheet
{
    private const string MONEY_FORMAT = '#,##0.00';

    /** Darker than Excel's own grid lines, so the tables stand out. */
    private const string LINE_COLOR = '9E9E9E';

    private const string HEADING_FILL = 'ECECEC';

    private const int MIN_WIDTH = 10;

    private const int MAX_WIDTH = 50;

    /** Writes the sheet to a temporary file and returns its path. The caller deletes it after sending. */
    public function write(string $propertyName, BookingSummaryDocument $summary): string
    {
        $path = sys_get_temp_dir().'/'.Str::uuid().'.xlsx';
        ['rows' => $rows, 'widths' => $widths] = $this->sheet($propertyName, $summary);

        $writer = SimpleExcelWriter::create($path, configureWriter: function (Writer $writer) use ($widths): void {
            foreach ($widths as $column => $width) {
                $writer->getOptions()->setColumnWidth($width, $column + 1);
            }
        })->noHeaderRow()->nameCurrentSheet($summary->reference);

        foreach ($rows as $row) {
            $writer->addRow($row);
        }

        $writer->close();

        return $path;
    }

    /**
     * The rows, and the width of each column from its longest table text. Without prices the charges, payments and
     * balance are left out, as on the PDF.
     *
     * @return array{rows: list<Row>, widths: array<int<0, max>, int>}
     */
    private function sheet(string $propertyName, BookingSummaryDocument $summary): array
    {
        $bold = (new Style)->withFontBold(true);
        $rows = [
            $this->row([$propertyName], [$bold]),
            $this->row([$summary->title.' · '.$summary->reference], [$bold]),
            $this->row([__('As at :date', ['date' => $summary->asAt->format('j M Y, H:i')])]),
            $this->row([__('Not a tax invoice')]),
        ];

        if ($summary->stamp !== null) {
            $rows[] = $this->row([$summary->stamp], [$bold]);
        }

        $rows[] = $this->row([]);

        foreach ($summary->strip as $cell) {
            $rows[] = $this->row([$cell['label'], $cell['value']]);

            foreach ($cell['lines'] as $line) {
                $rows[] = $this->row(['', $line]);
            }
        }

        if (! $summary->showPrices || ! $summary->hasCharges()) {
            return ['rows' => $rows, 'widths' => []];
        }

        $lines = $summary->lines;
        $withGroup = array_filter($lines->groups, fn ($group): bool => $group->heading !== null) !== [];
        $headings = [__('Date'), ...($withGroup ? [__('Group')] : []), ...($lines->showRoomColumn ? [__('Room')] : []), __('Description'), __('Nights'), __('Rate'), __('Amount')];
        $width = count($headings);
        $description = $width - 4;
        $amount = $width - 1;
        $currency = $summary->currency->getCurrencyCode();
        $table = [];

        $table[] = $this->tableRow($headings, heading: true);

        foreach ($lines->groups as $group) {
            foreach ($group->rows as $line) {
                $table[] = $this->tableRow($this->chargeValues($line, $withGroup ? $group->heading : null, $lines->showRoomColumn), money: [$amount - 1, $amount]);
            }
        }

        foreach ($lines->taxes as $tax) {
            $label = $lines->taxBreakdown && $tax->numbers !== [] ? $tax->label.' · '.implode(', ', $tax->numbers) : $tax->label;
            $table[] = $this->tableRow($this->placed($width, [$description => $label, $amount => $this->number($tax->amount)]), money: [$amount]);
        }

        $table[] = $this->tableRow($this->placed($width, [$description => __('Total :currency', ['currency' => $currency]), $amount => $this->number($lines->total)]), money: [$amount], total: true);
        $rows = [...$rows, $this->row([]), ...$table];

        foreach ($summary->taxNotes as $note) {
            $rows[] = $this->row([$note]);
        }

        $payments = [];

        if ($summary->payments !== []) {
            $payments[] = $this->tableRow($this->placed($width, [0 => __('Date'), 1 => __('Receipt'), $description => __('Payment'), $amount => __('Amount')]), heading: true);

            foreach ($summary->payments as $payment) {
                $payments[] = $this->tableRow(
                    $this->placed($width, [0 => $payment->date->format('j M Y'), 1 => $payment->receiptNumber ?? '', $description => $payment->text, $amount => $this->number($payment->amount)]),
                    money: [$amount],
                );
            }
        }

        if ($summary->balanceDue !== null) {
            $credit = BigDecimal::of($summary->balanceDue)->isNegative();
            $label = $credit ? __('Credit :currency', ['currency' => $currency]) : __('Balance due :currency', ['currency' => $currency]);
            $payments[] = $this->tableRow($this->placed($width, [$description => $label, $amount => $this->number(ltrim($summary->balanceDue, '-'))]), money: [$amount], total: true);
        }

        if ($payments !== []) {
            $rows = [...$rows, $this->row([]), ...$payments];
        }

        return ['rows' => $rows, 'widths' => $this->widths([...$table, ...$payments], $width)];
    }

    /**
     * @return list<int|float|string>
     */
    private function chargeValues(DocumentLineRow $line, ?string $group, bool $withRoom): array
    {
        return [
            $this->dates($line),
            ...($group !== null ? [$group] : []),
            ...($withRoom ? [$line->room ?? ''] : []),
            $line->description,
            $line->nights > 0 ? $line->nights : '',
            $line->summary ? '' : $this->number($line->unitAmount),
            $this->number($line->amount),
        ];
    }

    /**
     * A table row: every cell outlined, `money` cells with two decimals. A heading is bold on grey; a total is bold
     * with a strong rule on top.
     *
     * @param  list<int|float|string>  $values
     * @param  list<int>  $money
     */
    private function tableRow(array $values, array $money = [], bool $heading = false, bool $total = false): Row
    {
        $line = fn (BorderName $name): BorderPart => new BorderPart($name, self::LINE_COLOR, BorderWidth::THIN);
        $style = (new Style)->withBorder(new Border(
            $total ? new BorderPart(BorderName::TOP, '000000', BorderWidth::MEDIUM) : $line(BorderName::TOP),
            $line(BorderName::RIGHT),
            $line(BorderName::BOTTOM),
            $line(BorderName::LEFT),
        ));

        if ($heading) {
            $style = $style->withFontBold(true)->withBackgroundColor(self::HEADING_FILL);
        }

        if ($total) {
            $style = $style->withFontBold(true);
        }

        $styles = [];

        foreach (array_keys($values) as $index) {
            $styles[$index] = in_array($index, $money, true) ? $style->withFormat(self::MONEY_FORMAT) : $style;
        }

        return $this->row($values, $styles);
    }

    /**
     * Each column as wide as its longest text in the tables, within MIN_WIDTH and MAX_WIDTH characters.
     *
     * @param  list<Row>  $rows
     * @return array<int<0, max>, int>
     */
    private function widths(array $rows, int $columns): array
    {
        $widths = array_fill(0, $columns, self::MIN_WIDTH);

        foreach ($rows as $row) {
            foreach ($row->cells as $index => $cell) {
                $value = $cell->getValue();
                $length = is_float($value) ? mb_strlen(number_format($value, 2)) : mb_strlen((string) (is_scalar($value) ? $value : ''));
                $widths[$index] = min(self::MAX_WIDTH, max($widths[$index], $length + 2));
            }
        }

        return $widths;
    }

    /**
     * @param  array<int, int|float|string>  $values
     * @return list<int|float|string>
     */
    private function placed(int $width, array $values): array
    {
        return array_values(array_replace(array_fill(0, $width, ''), $values));
    }

    /** The dates as the PDF prints them, with the year: "12 Oct 2026", "12–15 Oct 2026" or "30 Oct – 2 Nov 2026". */
    private function dates(DocumentLineRow $line): string
    {
        if ($line->dateFrom->isSameDay($line->dateTo)) {
            return $line->dateFrom->format('j M Y');
        }

        if ($line->dateFrom->isSameMonth($line->dateTo)) {
            return $line->dateFrom->format('j').'–'.$line->dateTo->format('j M Y');
        }

        return $line->dateFrom->format('j M').' – '.$line->dateTo->format('j M Y');
    }

    /** A decimal string as a number cell. It is only written, never calculated with. */
    private function number(string $amount): float
    {
        return (float) $amount;
    }

    /**
     * Formulas are off: hotel and guest text that starts with "=" stays text.
     *
     * @param  list<int|float|string>  $values
     * @param  array<int, Style>  $styles
     */
    private function row(array $values, array $styles = []): Row
    {
        return Row::fromValuesWithStyles($values, $styles, detectFormulas: false);
    }
}
