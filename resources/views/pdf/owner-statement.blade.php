@extends('pdf.layout')

@php
    $month = \Carbon\CarbonImmutable::parse($snapshot['month']);
    $date = fn (string $value): string => \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y');
    $ownerAmountLabel = fn (string $amount): string => str_starts_with($amount, '-') ? __('Due from owner') : __('Owner amount');
    $totals = $snapshot['totals'];
@endphp

@section('title', __('Owner statement'))

@section('content')
    <table class="gap-24" style="border-bottom: 1pt solid; margin-bottom: 12pt">
        <tr>
            <td style="width: 40%; padding-bottom: 12pt">
                <div class="title">{{ __('Owner statement') }}</div>
                <div>{{ $month->translatedFormat('F Y') }}</div>
            </td>
            <td class="num">
                <div class="heading">{{ $snapshot['property']['name'] }}</div>
                <div>{{ $snapshot['property']['code'] }}</div>
            </td>
        </tr>
    </table>

    <table class="gap-24">
        <tr>
            <td>
                <div class="small muted">{{ __('Unit owner') }}</div>
                <div class="heading">{{ $snapshot['owner']['name'] }}</div>
            </td>
            <td>
                <div class="small muted">{{ __('Date issued') }}</div>
                <div>{{ $issuedOn }}</div>
            </td>
            <td>
                <div class="small muted">{{ __('Revenue base') }}</div>
                <div>{{ \App\Enums\OwnerRevenueBase::from($snapshot['revenue_base'])->label() }}</div>
            </td>
        </tr>
    </table>

    @foreach ($snapshot['lines'] as $line)
        <table class="gap-24">
            <thead>
                <tr class="rule">
                    <th colspan="2">
                        {{ $line['room_number'] }} · {{ $line['room_type'] }}
                        @if ($line['owned_from'] !== $month->toDateString() || $line['owned_to'] !== $month->endOfMonth()->toDateString())
                            <div class="small muted">{{ $date($line['owned_from']) }} – {{ $date($line['owned_to']) }}</div>
                        @endif
                    </th>
                    <th class="num">{{ $snapshot['currency'] }}</th>
                </tr>
            </thead>
            <tbody>
                <tr class="rule"><td>{{ __('Nights') }}</td><td class="num" colspan="2">{{ $line['nights'] }}</td></tr>
                <tr class="rule"><td>{{ __('Revenue') }}</td><td class="num" colspan="2">{{ $line['revenue'] }}</td></tr>
                @foreach ($line['costs'] as $cost)
                    <tr class="rule"><td>{{ $cost['name'] }}</td><td class="num" colspan="2">{{ $cost['amount'] }}</td></tr>
                @endforeach
                <tr class="rule"><td>{{ __('Costs') }}</td><td class="num" colspan="2">{{ $line['costs_total'] }}</td></tr>
                <tr class="rule"><td>{{ __('Distributable') }}</td><td class="num" colspan="2">{{ $line['net'] }}</td></tr>
                <tr class="total">
                    <td>{{ $ownerAmountLabel($line['owner_amount']) }}</td>
                    <td class="num">{{ $line['share_percent'] }}%</td>
                    <td class="num">{{ ltrim($line['owner_amount'], '-') }}</td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <table class="gap-24">
        <thead>
            <tr class="rule"><th>{{ __('Totals') }}</th><th class="num">{{ $snapshot['currency'] }}</th></tr>
        </thead>
        <tbody>
            <tr class="rule"><td>{{ __('Revenue') }}</td><td class="num">{{ $totals['revenue'] }}</td></tr>
            <tr class="rule"><td>{{ __('Costs') }}</td><td class="num">{{ $totals['costs'] }}</td></tr>
            <tr class="rule"><td>{{ __('Distributable') }}</td><td class="num">{{ $totals['net'] }}</td></tr>
            <tr class="total"><td>{{ $ownerAmountLabel($totals['owner_amount']) }}</td><td class="num">{{ ltrim($totals['owner_amount'], '-') }}</td></tr>
        </tbody>
    </table>
@endsection
