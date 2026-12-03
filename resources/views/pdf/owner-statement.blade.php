@extends('pdf.layout')

@php
    $month = \Carbon\CarbonImmutable::parse($snapshot['month']);
    $date = fn (string $value): string => \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y');
    $ownerAmountLabel = fn (string $amount): string => str_starts_with($amount, '-') ? __('Due from owner') : __('Owner amount');
    $totals = $snapshot['totals'];
@endphp

@section('title', __('Owner statement'))

@push('head')
    <style>
        .letterhead { border-bottom: 1.5pt solid #28624e; }
        .title { color: #1c483b; }
        .balance { background: #e7f1eb; color: #173f31; }
        .balance td, .balance td:last-child { padding: 10pt 12pt; vertical-align: middle; font-weight: bold; }
        .balance .heading { font-size: 16pt; }
        .metrics { table-layout: fixed; background: #f5f7f5; }
        .metrics td, .metrics td:last-child { padding: 8pt 12pt; }
        .unit { page-break-inside: avoid; }
        .unit thead th, .unit thead th:last-child { background: #eef2ef; color: #254a3b; padding: 6pt 8pt; }
        .unit td, .unit td:last-child { padding: 3pt 8pt; }
        .unit .total td { color: #173f31; padding-top: 5pt; padding-bottom: 5pt; }
    </style>
@endpush

@section('content')
    <table class="letterhead">
        <tr>
            <td class="property-details">
                <div class="heading">{{ $snapshot['property']['name'] }}</div>
                <div class="small muted">{{ $snapshot['property']['code'] }}</div>
            </td>
            <td class="document-heading">
                <div class="title">{{ __('Owner statement') }}</div>
                <div>{{ $month->translatedFormat('F Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="info-strip gap-16">
        <tr>
            <td><div class="small muted">{{ __('Unit owner') }}</div><div class="heading">{{ $snapshot['owner']['name'] }}</div></td>
            <td><div class="small muted">{{ __('Date issued') }}</div>{{ $issuedOn }}</td>
            <td><div class="small muted">{{ __('Revenue base') }}</div>{{ \App\Enums\OwnerRevenueBase::from($snapshot['revenue_base'])->label() }}</td>
        </tr>
    </table>

    <table class="balance gap-16">
        <tr>
            <td>{{ $ownerAmountLabel($totals['owner_amount']) }}</td>
            <td class="num heading">{{ $snapshot['currency'] }} {{ ltrim($totals['owner_amount'], '-') }}</td>
        </tr>
    </table>
    <table class="metrics">
        <tr>
            @foreach (['revenue' => __('Revenue'), 'costs' => __('Costs'), 'net' => __('Distributable')] as $key => $label)
                <td><div class="small muted">{{ $label }}</div><strong>{{ $snapshot['currency'] }} {{ $totals[$key] }}</strong></td>
            @endforeach
        </tr>
    </table>

    @foreach ($snapshot['lines'] as $line)
        <table class="unit gap-16">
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

@endsection
