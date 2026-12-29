{{--
    One charges table of a proforma: the lines, the taxes, then the total rows. Expects $groups
    (App\Services\Folio\DocumentLineGroups), $currency (Brick\Money\Currency) and $totals, a list of [label, amount]. A lone group prints
    its room and guest under its first line; two or more print them as headings.
    With tax columns each line has its quantity, unit price and percentage taxes, and `proforma-totals` prints the taxes and
    the total instead. See docs/12-reservations/08-booking-summary.md#layout.
--}}
@php
    /** @var \App\Services\Folio\DocumentLineGroups $groups */
    /** @var \Brick\Money\Currency $currency */
    /** @var list<array{0: string, 1: string}> $totals */
    $room = $groups->showRoomColumn;
    $columns = $groups->taxColumns;
    $span = ($room ? 3 : 2) + ($columns === null ? 0 : ($columns->hasTax ? 5 : 2));
    $money = fn (string $amount): string => number_format((float) $amount, 2);
    $single = count($groups->groups) === 1;
    $dates = fn (\App\Services\Folio\DocumentLineRow $row): string => $row->dateFrom->isSameDay($row->dateTo)
        ? $row->dateFrom->format('j M')
        : \App\Services\Folio\DateRange::short($row->dateFrom, $row->dateTo);
@endphp
<table class="gap-8 {{ $columns !== null ? 'tax-columns' : '' }}">
    <thead>
        <tr class="rule">
            <td class="small muted" style="width: {{ $columns?->hasTax ? 11 : 17 }}%;">{{ __('Date') }}</td>
            @if ($room)
                <td class="small muted" style="width: {{ $columns?->hasTax ? 8 : 12 }}%;">{{ __('Room') }}</td>
            @endif
            <td class="small muted">{{ __('Description') }}</td>
            @if ($columns !== null)
                <td class="muted num" style="width: 5%;">{{ __('Qty') }}</td>
                <td class="muted num" style="width: {{ $columns->hasTax ? 11 : 15 }}%;">{{ __('Unit price') }}</td>
                <td class="muted num" style="width: {{ $columns->hasTax ? 13 : 15 }}%;">{{ $columns->totalExcluding() }}</td>
                @if ($columns->hasTax)
                    <td class="muted num" style="width: 8%;">{{ __('Tax rate') }}</td>
                    <td class="muted num" style="width: 9%;">{{ $columns->tax() }}</td>
                    <td class="muted num" style="width: 13%;">{{ $columns->totalIncluding() }}</td>
                @endif
            @else
                <td class="small muted num" style="width: 20%;">{{ __('Amount (:currency)', ['currency' => $currency->getCurrencyCode()]) }}</td>
            @endif
        </tr>
    </thead>
    @foreach ($groups->groups as $group)
        @if (! $single && $group->heading !== null)
            <tr class="rule">
                <th colspan="{{ $span + 1 }}">{{ $group->heading }}</th>
            </tr>
        @endif
        @foreach ($group->rows as $row)
            <tr class="rule">
                <td class="muted nowrap">{{ $dates($row) }}</td>
                @if ($room)
                    <td>{{ $row->room }}</td>
                @endif
                <td>
                    {{ $columns !== null && ! $row->summary ? $row->description : $row->text() }}
                    @if ($single && $loop->first && $group->heading !== null && $group->heading !== __('Other charges'))
                        <div class="small muted">{{ $group->heading }}</div>
                    @endif
                </td>
                @if ($columns !== null)
                    <td class="num">{{ $row->tax->quantity }}</td>
                    <td class="num">{{ $row->tax->unitPrice() !== null ? $money($row->tax->unitPrice()) : '' }}</td>
                    <td class="num">{{ $money($row->tax->net) }}</td>
                    @if ($columns->hasTax)
                        <td class="num">{{ $row->tax->rate }}</td>
                        <td class="num">{{ $money($row->tax->amount) }}</td>
                        <td class="num">{{ $money($row->tax->total()) }}</td>
                    @endif
                @else
                    <td class="num">{{ $money($row->amount) }}</td>
                @endif
            </tr>
        @endforeach
    @endforeach
    @foreach ($columns !== null ? [] : $groups->taxes as $tax)
        <tr class="sum">
            <td colspan="{{ $span }}" class="num">{{ $tax->label }}</td>
            <td class="num">{{ $money($tax->amount) }}</td>
        </tr>
    @endforeach
    @foreach ($columns !== null ? [] : $totals as [$label, $amount])
        <tr class="total sum">
            <td colspan="{{ $span }}" class="num">{{ $label }}</td>
            <td class="num">{{ $money($amount) }}</td>
        </tr>
    @endforeach
</table>
