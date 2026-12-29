{{--
    One charges table of a proforma: each line with its quantity, unit price and total, and with tax columns its percentage
    taxes. `proforma-totals` prints the taxes and the totals below. Expects $groups (App\Services\Folio\DocumentLineGroups,
    with its amountColumns). A lone group prints its room and guest under its first line; two or more print them as headings.
    See docs/12-reservations/08-booking-summary.md#amount-columns.
--}}
@php
    /** @var \App\Services\Folio\DocumentLineGroups $groups */
    $room = $groups->showRoomColumn;
    $columns = $groups->amountColumns;
    $span = ($room ? 6 : 5) + ($columns->hasTax ? 3 : 0);
    $money = fn (string $amount): string => number_format((float) $amount, 2);
    $single = count($groups->groups) === 1;
    $dates = fn (\App\Services\Folio\DocumentLineRow $row): string => $row->dateFrom->isSameDay($row->dateTo)
        ? $row->dateFrom->format('j M')
        : \App\Services\Folio\DateRange::short($row->dateFrom, $row->dateTo);
@endphp
<table class="gap-8 {{ $columns->hasTax ? 'tax-columns' : '' }}">
    <thead>
        <tr class="rule">
            <td class="small muted" style="width: {{ $columns->hasTax ? 11 : 17 }}%;">{{ __('Date') }}</td>
            @if ($room)
                <td class="small muted" style="width: {{ $columns->hasTax ? 8 : 12 }}%;">{{ __('Room') }}</td>
            @endif
            <td class="small muted">{{ __('Description') }}</td>
            <td class="small muted num" style="width: {{ $columns->hasTax ? 5 : 8 }}%;">{{ __('Qty') }}</td>
            <td class="small muted num" style="width: {{ $columns->hasTax ? 11 : 15 }}%;">{{ __('Unit price') }}</td>
            <td class="small muted num" style="width: {{ $columns->hasTax ? 13 : 15 }}%;">{{ $columns->totalExcluding() }}</td>
            @if ($columns->hasTax)
                <td class="small muted num" style="width: {{ $columns->code === null ? 12 : 8 }}%;">{{ __('Tax rate') }}</td>
                <td class="small muted num" style="width: 9%;">{{ $columns->tax() }}</td>
                <td class="small muted num" style="width: 13%;">{{ $columns->totalIncluding() }}</td>
            @endif
        </tr>
    </thead>
    @foreach ($groups->groups as $group)
        @if (! $single && $group->heading !== null)
            <tr class="rule">
                <th colspan="{{ $span }}">{{ $group->heading }}</th>
            </tr>
        @endif
        @foreach ($group->rows as $row)
            <tr class="rule">
                <td class="muted nowrap">{{ $dates($row) }}</td>
                @if ($room)
                    <td>{{ $row->room }}</td>
                @endif
                <td>
                    {{ $row->summary ? $row->text() : $row->description }}
                    @if ($single && $loop->first && $group->heading !== null && $group->heading !== __('Other charges'))
                        <div class="small muted">{{ $group->heading }}</div>
                    @endif
                </td>
                <td class="num">{{ $row->tax->quantity }}</td>
                <td class="num">{{ $row->tax->unitPrice() !== null ? $money($row->tax->unitPrice()) : '' }}</td>
                <td class="num">{{ $money($row->tax->net) }}</td>
                @if ($columns->hasTax)
                    <td class="num">{{ $row->tax->rate }}</td>
                    <td class="num">{{ $money($row->tax->amount) }}</td>
                    <td class="num">{{ $money($row->tax->total()) }}</td>
                @endif
            </tr>
        @endforeach
    @endforeach
</table>
