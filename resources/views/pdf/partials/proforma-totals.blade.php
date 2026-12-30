{{--
    The totals block of a proforma: the amount in words on the left, and the gross, each tax, the rounding when there is one, the total, the
    payment and the balance on the right. Expects $totals (App\Services\Folio\DocumentTotals), $code (the currency code) and
    $words (string or null). See docs/12-reservations/08-booking-summary.md#totals-block.
--}}
@php
    /** @var \App\Services\Folio\DocumentTotals $totals */
    /** @var string $code */
    /** @var string|null $words */
    $money = fn (string $amount): string => number_format((float) $amount, 2);
    $credit = \Brick\Math\BigDecimal::of($totals->balance)->isNegative();
    $rows = [
        [__('Gross'), $totals->gross, false],
        ...array_map(fn ($tax): array => [$tax->label, $tax->amount, false], $totals->taxes),
        ...($totals->rounding === null ? [] : [[__('Rounding'), $totals->rounding, false]]),
        [__('Total amount'), $totals->total, true],
        [__('Payment'), $totals->payment, false],
        [$credit ? __('Credit') : __('Balance due'), ltrim($totals->balance, '-'), true],
    ];
    // The left side is 254pt wide, and a letter is about half the font size.
    $width = (int) floor(508 / (($print?->fontSize->points() ?? 9.0) - 1));
@endphp
<table class="gap-8" style="page-break-inside: avoid;">
    <tr style="page-break-inside: avoid;">
        <td style="width: 54%; padding-right: 24pt; vertical-align: bottom;">
            @foreach ($words !== null ? \App\Services\Folio\DocumentText::balanced($words, $width) : [] as $line)
                <div class="small muted">{{ $line }}</div>
            @endforeach
        </td>
        <td style="padding: 0;">
            <table class="totals">
                @foreach ($rows as [$label, $amount, $strong])
                    <tr @class(['sum', 'total' => $strong])>
                        <td>{{ $label }} ({{ $code }})</td>
                        <td class="num">{{ $money($amount) }}</td>
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
