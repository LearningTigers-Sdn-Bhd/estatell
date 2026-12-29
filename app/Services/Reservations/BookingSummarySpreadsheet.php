<?php

namespace App\Services\Reservations;

use App\Models\Property;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentLineRow;
use App\Services\Folio\DocumentTaxColumns;
use App\Services\Folio\DocumentTaxLine;
use App\Services\Folio\DocumentTotals;
use App\Services\Property\PrintLayout;
use App\Services\Property\PrintProfile;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ImageCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

use function Symfony\Component\String\u;

/**
 * The booking summary as one Excel sheet that looks like the PDF and still works as a sheet. It writes the same
 * `BookingSummaryDocument` and letterhead the PDF prints: the logo, the property details and the title, the info strip,
 * the rooms, the charges, the payments, the balance due, the policy and the payment details. Amounts are number cells;
 * a payment is negative, as in the ledger. Text never becomes a formula. No cell is ever merged, so the columns can be
 * added up, filtered and copied: a long text takes one row per line instead.
 * See docs/12-reservations/08-booking-summary.md#excel-layout.
 */
class BookingSummarySpreadsheet
{
    private const string MONEY_FORMAT = '#,##0.00';

    private const string FONT = 'Calibri';

    private const int FONT_SIZE = 11;

    private const string LINE_COLOR = '9E9E9E';

    private const string HEADING_FILL = 'ECECEC';

    private const string MUTED_COLOR = '6B6B6B';

    private const string STAMP_COLOR = 'B3261E';

    private const int MIN_WIDTH = 10;

    private const int MAX_WIDTH = 50;

    /** Leaves room for the property details on the left and the title on the right. */
    private const int MIN_DESCRIPTION_WIDTH = 36;

    /** The logo box of the PDF letterhead, 72 × 48 pt, in pixels. */
    private const int LOGO_WIDTH = 96;

    private const int LOGO_HEIGHT = 64;

    /** The rows the logo floats over: the title row and two text rows, 54 pt in all. */
    private const int LOGO_ROWS = 3;

    private const float TITLE_ROW_HEIGHT = 24;

    private const float TEXT_ROW_HEIGHT = 15;

    public function __construct(private PrintProfile $printProfile) {}

    /** Writes the sheet to a temporary file and returns its path. The caller deletes it after sending. */
    public function write(Property $property, BookingSummaryDocument $summary): string
    {
        $path = sys_get_temp_dir().'/'.Str::uuid().'.xlsx';
        $print = $this->printProfile->for($property);
        $logo = $this->logo($print);

        try {
            ['rows' => $rows, 'widths' => $widths] = $this->sheet($print, $logo, $summary);

            $writer = new Writer(new Options(
                FALLBACK_STYLE: $this->style(),
                DEFAULT_ROW_HEIGHT: self::TEXT_ROW_HEIGHT,
                pageSetup: new PageSetup(PageOrientation::PORTRAIT, PaperSize::A4, fitToHeight: 0, fitToWidth: 1),
            ));

            foreach ($widths as $column => $width) {
                $writer->getOptions()->setColumnWidth($width, $column + 1);
            }

            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName($summary->reference);
            $writer->getCurrentSheet()->setSheetView(new SheetView(showGridLines: false));
            $writer->addRows($this->withSharedStyles($rows));
            $writer->close();
        } finally {
            if ($logo !== null) {
                File::delete($logo->getValue());
            }
        }

        return $path;
    }

    /**
     * The rows in the order of the PDF, and the width of each column. Without prices the charges, payments and
     * balance are left out, as on the PDF.
     *
     * @return array{rows: list<Row>, widths: array<int<0, max>, int>}
     */
    private function sheet(PrintLayout $print, ?ImageCell $logo, BookingSummaryDocument $summary): array
    {
        $lines = $summary->lines;
        $withGroup = $lines !== null && array_filter($lines->groups, fn ($group): bool => $group->heading !== null) !== [];
        $withRoom = $lines !== null && $lines->showRoomColumn;
        $before = [__('Date'), ...($withGroup ? [__('Group')] : []), ...($withRoom ? [__('Room')] : [])];
        $description = count($before);
        $headings = [...$before, __('Description'), ...$this->amountHeadings($lines)];
        $columns = count($headings);
        $charges = $summary->showPrices && $summary->hasCharges() ? $this->charges($summary, $headings, $description, $withGroup) : [];
        $payments = $summary->showPrices ? $this->payments($summary, $columns, $description) : [];
        $labels = array_map(fn (array $cell): Row => $this->row([$cell['label']]), $summary->strip);
        $rooms = $this->rooms($summary);
        $widths = $this->widths([...$labels, ...$rooms, ...$charges, ...$payments], $columns, $description);
        $textWidth = array_sum($widths);

        $rows = [...$this->letterhead($print, $logo, $summary, $columns), $this->row([]), ...$this->strip($summary)];

        if ($summary->rooms !== []) {
            $rows = [...$rows, ...$this->section(__($summary->roomsHeading), [], $textWidth), ...$rooms];
        }

        if ($summary->showPrices) {
            $rows = [...$rows, ...$this->section(__('Charges'), $charges === [] ? [__('No charges')] : [], $textWidth), ...$charges, ...$this->text($summary->taxNotes, $textWidth, muted: true)];
        }

        if ($payments !== []) {
            $rows = [...$rows, ...($summary->payments !== [] ? $this->section(__('Payments'), [], $textWidth) : [$this->row([])]), ...$payments];
        }

        if ($summary->balanceInWords !== null) {
            $rows = [...$rows, ...$this->text([$summary->balanceInWords], $textWidth, muted: true)];
        }

        if ($summary->cancellationPolicy !== []) {
            $rows = [...$rows, ...$this->section(__('Cancellation policy'), $summary->cancellationPolicy, $textWidth)];
        }

        $paymentDetails = [...$summary->bankAccounts, ...($summary->paymentDetails !== null ? [$summary->paymentDetails] : [])];

        if ($paymentDetails !== []) {
            $rows = [...$rows, ...$this->section(__('Payment details'), $paymentDetails, $textWidth)];
        }

        if ($print->footerText !== null) {
            $rows = [...$rows, $this->row([]), ...$this->text([$print->footerText], $textWidth, muted: true)];
        }

        return ['rows' => $rows, 'widths' => $widths];
    }

    /**
     * The logo and the property details from the first column, the title on the right in the last one, and the strong
     * rule under them. The logo floats over its own rows, so it never moves a column.
     *
     * @return list<Row>
     */
    private function letterhead(PrintLayout $print, ?ImageCell $logo, BookingSummaryDocument $summary, int $columns): array
    {
        $style = $this->style();
        $muted = $style->withFontColor(self::MUTED_COLOR);
        $left = [
            [$print->propertyName, $style->withFontBold(true)->withFontSize(self::FONT_SIZE + 2)],
            ...array_map(fn (string $line): array => [$line, $style], [...($print->legalName !== null ? [$print->legalName] : []), ...$print->addressLines, ...$print->contactLines]),
            ...array_map(fn (string $line): array => [$line, $muted], $print->registrationLines),
        ];
        $right = [
            [$summary->title, $style->withFontBold(true)->withFontSize(self::FONT_SIZE + 5)],
            [$summary->reference, $style],
            [__('As at :date', ['date' => $summary->asAt->format('j M Y, H:i')]), $muted],
            [__('Not a tax invoice'), $muted],
            ...($summary->stamp !== null ? [[$summary->stamp, $style->withFontBold(true)->withFontColor(self::STAMP_COLOR)]] : []),
        ];

        if ($logo !== null) {
            $left = [...array_fill(0, self::LOGO_ROWS, ['', $style]), ...$left];
        }

        $count = max(count($left), count($right));
        $rule = new Border(new BorderPart(BorderName::BOTTOM, '000000', BorderWidth::MEDIUM));
        $rows = [];

        for ($index = 0; $index < $count; $index++) {
            $styles = array_fill(0, $columns, $style);
            [$leftText, $styles[0]] = $left[$index] ?? ['', $style];
            [$rightText, $rightStyle] = $right[$index] ?? ['', $style];
            $styles[$columns - 1] = $rightStyle->withCellAlignment(CellAlignment::RIGHT);

            if ($index === $count - 1) {
                $styles = array_map(fn (Style $cell): Style => $cell->withBorder($rule), $styles);
            }

            $row = $this->row($this->placed($columns, [0 => $leftText, $columns - 1 => $rightText]), $styles);

            if ($index === 0 && $logo !== null) {
                $row = $row->withCells(array_replace($row->cells, [0 => $logo]));
            }

            $rows[] = $index < self::LOGO_ROWS ? $row->withHeight($index === 0 ? self::TITLE_ROW_HEIGHT : self::TEXT_ROW_HEIGHT) : $row;
        }

        return $rows;
    }

    /**
     * The logo in a temporary file, which the writer needs, sized to fit the PDF's logo box and never enlarged. Null
     * when the property prints no logo or the file is not a readable image.
     */
    private function logo(PrintLayout $print): ?ImageCell
    {
        if ($print->logoDataUri === null) {
            return null;
        }

        $contents = (string) base64_decode(Str::after($print->logoDataUri, 'base64,'));
        $size = @getimagesizefromstring($contents);

        if ($size === false || $size[0] === 0 || $size[1] === 0) {
            return null;
        }

        $scale = min(1, self::LOGO_WIDTH / $size[0], self::LOGO_HEIGHT / $size[1]);
        $path = sys_get_temp_dir().'/'.Str::uuid().($size[2] === IMAGETYPE_PNG ? '.png' : '.jpg');
        File::put($path, $contents);

        return new ImageCell($path, max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale)));
    }

    /**
     * The info strip, stacked: the label in the first column, its value and lines in the second.
     *
     * @return list<Row>
     */
    private function strip(BookingSummaryDocument $summary): array
    {
        $muted = $this->style()->withFontColor(self::MUTED_COLOR);
        $rows = [];

        foreach ($summary->strip as $cell) {
            $rows[] = $this->row([$cell['label'], $cell['value']], [$muted]);

            foreach ($cell['lines'] as $line) {
                $rows[] = $this->row(['', $line]);
            }
        }

        return $rows;
    }

    /**
     * An empty row, the bold heading, then the texts.
     *
     * @param  list<string>  $texts
     * @return list<Row>
     */
    private function section(string $heading, array $texts, int $width): array
    {
        return [$this->row([]), $this->row([$heading], [$this->style()->withFontBold(true)->withFontSize(self::FONT_SIZE + 2)]), ...$this->text($texts, $width)];
    }

    /**
     * Each text in the first column, one row per line of at most `width` characters, so it stays inside the tables'
     * width without a merged cell. A wide character, such as a Chinese one, counts as two.
     *
     * @param  list<string>  $texts
     * @return list<Row>
     */
    private function text(array $texts, int $width, bool $muted = false): array
    {
        $style = $muted ? $this->style()->withFontColor(self::MUTED_COLOR) : $this->style();
        $rows = [];

        foreach ($texts as $text) {
            foreach (preg_split('/\R/u', $text) ?: [] as $line) {
                $characters = intdiv($width * max(1, mb_strlen($line)), max(1, mb_strwidth($line)));

                foreach (explode("\n", (string) u($line)->wordwrap($characters, "\n", true)) as $part) {
                    $rows[] = $this->row([rtrim($part)], [$style]);
                }
            }
        }

        return $rows;
    }

    /**
     * The Rooms table, in the first four columns: the dates, the name, the guest and the guest count.
     *
     * @return list<Row>
     */
    private function rooms(BookingSummaryDocument $summary): array
    {
        if ($summary->rooms === []) {
            return [];
        }

        return [
            $this->tableRow(array_map(fn (string $heading): string => __($heading), $summary->roomColumns), heading: true),
            ...array_map(fn (BookingSummaryRoom $room): Row => $this->tableRow([$room->dates, $room->note === null ? $room->name : $room->name.', '.$room->note, $room->detail, $room->quantity]), $summary->rooms),
        ];
    }

    /**
     * The headings after Description: the nights, rate and amount, or the tax columns of the PDF.
     *
     * @return list<string>
     */
    private function amountHeadings(?DocumentLineGroups $lines): array
    {
        $tax = $lines?->taxColumns;

        return match (true) {
            $tax === null => [__('Nights'), __('Rate'), __('Amount')],
            $tax->hasTax => [__('Qty'), __('Unit price'), $tax->totalExcluding(), __('Tax rate'), $tax->tax(), $tax->totalIncluding()],
            default => [__('Qty'), __('Unit price'), $tax->totalExcluding()],
        };
    }

    /**
     * The Charges table: the headings, the lines, the taxes and the total. With tax columns the totals block of the PDF
     * follows the lines.
     *
     * @param  list<string>  $headings
     * @return list<Row>
     */
    private function charges(BookingSummaryDocument $summary, array $headings, int $description, bool $withGroup): array
    {
        $lines = $summary->lines;
        $columns = count($headings);
        $taxColumns = $lines->taxColumns;
        $amount = $columns - 1;
        $rows = [$this->tableRow($headings, money: range($description + 1, $amount), heading: true)];
        // Every tax column but the quantity and the rate holds an amount.
        $money = $taxColumns === null ? [$amount - 1, $amount] : array_values(array_diff(range($description + 2, $amount), $taxColumns->hasTax ? [$description + 4] : []));

        foreach ($lines->groups as $group) {
            foreach ($group->rows as $line) {
                $rows[] = $this->tableRow($this->chargeValues($line, $withGroup ? (string) $group->heading : null, $lines->showRoomColumn, $taxColumns), money: $money);
            }
        }

        if ($summary->totals !== null) {
            return [...$rows, ...$this->totals($summary->totals, $summary->currency->getCurrencyCode(), $columns, $description)];
        }

        foreach ($lines->taxes as $tax) {
            $label = $tax->numbers !== [] ? $tax->label.', '.implode(', ', $tax->numbers) : $tax->label;
            $rows[] = $this->tableRow($this->placed($columns, [$description => $label, $amount => $this->number($tax->amount)]), money: [$amount]);
        }

        $rows[] = $this->tableRow($this->placed($columns, [$description => (string) __('Total :currency', ['currency' => $summary->currency->getCurrencyCode()]), $amount => $this->number($lines->total)]), money: [$amount], total: true);

        return $rows;
    }

    /**
     * The totals block under the lines, in the last column.
     *
     * @return list<Row>
     */
    private function totals(DocumentTotals $totals, string $currency, int $columns, int $description): array
    {
        $row = fn (string $label, string $amount, bool $total = false): Row => $this->tableRow($this->placed($columns, [$description => $label.' '.$currency, $columns - 1 => $this->number($amount)]), money: [$columns - 1], total: $total);

        return [
            $row(__('Gross'), $totals->gross),
            ...array_map(fn (DocumentTaxLine $tax): Row => $row($tax->label, $tax->amount), $totals->taxes),
            $row(__('Total amount'), $totals->total, true),
            $row(__('Payment'), $totals->payment),
            $row(BigDecimal::of($totals->balance)->isNegative() ? __('Credit') : __('Balance due'), ltrim($totals->balance, '-'), true),
        ];
    }

    /**
     * The Payments table in the columns of the Charges table: the headings and payments, when there are any, and the balance due,
     * unless the totals block already has it.
     *
     * @return list<Row>
     */
    private function payments(BookingSummaryDocument $summary, int $columns, int $description): array
    {
        $amount = $columns - 1;
        $currency = $summary->currency->getCurrencyCode();
        $rows = [];

        if ($summary->payments !== []) {
            $rows[] = $this->tableRow($this->paymentRow($columns, $description, __('Date'), __('Receipt'), __('Payment'), __('Amount')), money: [$amount], heading: true);

            foreach ($summary->payments as $payment) {
                $rows[] = $this->tableRow($this->paymentRow($columns, $description, $payment->date->format('j M Y'), $payment->receiptNumber ?? '', $payment->text, $this->number($payment->amount)), money: [$amount]);
            }
        }

        if ($summary->balanceDue !== null && $summary->totals === null) {
            $credit = BigDecimal::of($summary->balanceDue)->isNegative();
            $label = (string) ($credit ? __('Credit :currency', ['currency' => $currency]) : __('Balance due :currency', ['currency' => $currency]));
            $rows[] = $this->tableRow($this->placed($columns, [$description => $label, $amount => $this->number(ltrim($summary->balanceDue, '-'))]), money: [$amount], total: true);
        }

        return $rows;
    }

    /**
     * The receipt number has its own column only when the Charges table has a Group or Room column before Description.
     * Otherwise it goes after the payment text.
     *
     * @return list<int|float|string>
     */
    private function paymentRow(int $columns, int $description, string $date, string $receipt, string $text, float|string $amount): array
    {
        return $this->placed($columns, $description > 1
            ? [0 => $date, 1 => $receipt, $description => $text, $columns - 1 => $amount]
            : [0 => $date, $description => $text, $description + 1 => $receipt, $columns - 1 => $amount]);
    }

    /**
     * @return list<int|float|string>
     */
    private function chargeValues(DocumentLineRow $line, ?string $group, bool $withRoom, ?DocumentTaxColumns $taxColumns): array
    {
        $before = [
            $this->dates($line),
            ...($group !== null ? [$group] : []),
            ...($withRoom ? [$line->room ?? ''] : []),
        ];

        if ($taxColumns !== null && $line->tax !== null) {
            $unitPrice = $line->tax->unitPrice();

            return [
                ...$before,
                $line->summary ? $line->text() : $line->description,
                $line->tax->quantity ?? '',
                $unitPrice === null ? '' : $this->number($unitPrice),
                $this->number($line->tax->net),
                ...($taxColumns->hasTax ? [$line->tax->rate ?? '', $this->number($line->tax->amount), $this->number($line->tax->total())] : []),
            ];
        }

        return [
            ...$before,
            $line->description,
            $line->nights > 0 ? $line->nights : '',
            $line->summary ? '' : $this->number($line->unitAmount),
            $this->number($line->amount),
        ];
    }

    /**
     * A table row: every cell outlined, `money` cells with two decimals. A heading is bold on grey, with
     * the `money` headings on the right above their amounts; a total is bold
     * with a strong rule on top.
     *
     * @param  list<int|float|string>  $values
     * @param  list<int>  $money
     */
    private function tableRow(array $values, array $money = [], bool $heading = false, bool $total = false): Row
    {
        $line = fn (BorderName $name): BorderPart => new BorderPart($name, self::LINE_COLOR, BorderWidth::THIN);
        $style = $this->style()->withBorder(new Border(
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
            $styles[$index] = match (true) {
                ! in_array($index, $money, true) => $style,
                $heading => $style->withCellAlignment(CellAlignment::RIGHT),
                default => $style->withFormat(self::MONEY_FORMAT),
            };
        }

        return $this->row($values, $styles);
    }

    /**
     * Each column as wide as its longest text in these rows, within MIN_WIDTH and MAX_WIDTH characters.
     *
     * @param  list<Row>  $rows
     * @param  int<0, max>  $description
     * @return array<int<0, max>, int>
     */
    private function widths(array $rows, int $columns, int $description): array
    {
        $widths = array_fill(0, $columns, self::MIN_WIDTH);
        $widths[$description] = self::MIN_DESCRIPTION_WIDTH;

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
        return Row::fromValuesWithStyles($values, $styles + array_fill_keys(array_keys($values), $this->style()), detectFormulas: false);
    }

    /**
     * Cells that look the same share one style. The writer stores a font per style object, and Excel allows only a
     * limited number of fonts in a file, which a large group would pass.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private function withSharedStyles(array $rows): array
    {
        $shared = [];

        return array_map(function (Row $row) use (&$shared): Row {
            return $row->withCells(array_map(function (Cell $cell) use (&$shared): Cell {
                return $cell->style === null ? $cell : $cell->withStyle($shared[serialize($cell->style)] ??= $cell->style);
            }, $row->cells));
        }, $rows);
    }

    /** The one font of the sheet. A style without a font would fall back to the writer's own. */
    private function style(): Style
    {
        return (new Style)->withFontName(self::FONT)->withFontSize(self::FONT_SIZE);
    }
}
