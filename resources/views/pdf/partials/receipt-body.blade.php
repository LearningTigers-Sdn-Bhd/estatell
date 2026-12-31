@php
    /** @var \App\Services\Payments\ReceiptDocument $receipt */
    $money = fn (string $amount): string => trim($receipt->currency.' '.number_format((float) $amount, 2));
@endphp

@component('pdf.partials.letterhead', ['print' => $print])
    <div class="title">{{ __('Receipt') }}</div>
    <div>{{ $receipt->receiptNumber }}</div>
    <div class="small muted">{{ $receipt->postingDate }}</div>
@endcomponent

<table class="gap-24">
    <tr class="rule"><td class="label">{{ __('Received from') }}</td><td>{{ $receipt->payerName }}</td></tr>
    @if ($receipt->trip !== null)
        <tr class="rule"><td class="label">{{ __('Trip') }}</td><td>{{ $receipt->trip }}</td></tr>
    @else
        <tr class="rule"><td class="label">{{ __('Reservation') }}</td><td>{{ $receipt->reservationReference }}</td></tr>
        <tr class="rule"><td class="label">{{ __('Folio') }}</td><td>{{ $receipt->folioNumber }}</td></tr>
    @endif
    <tr class="rule"><td class="label">{{ __('Method') }}</td><td>{{ $receipt->method }}</td></tr>
    @if ($receipt->reference !== null)
        <tr class="rule"><td class="label">{{ __('Reference') }}</td><td>{{ $receipt->reference }}</td></tr>
    @endif
    <tr class="rule"><td class="label">{{ __('Purpose') }}</td><td>{{ $receipt->purpose }}</td></tr>
    @if ($receipt->receivedOn !== null)
        <tr class="rule"><td class="label">{{ __('Received on') }}</td><td>{{ $receipt->receivedOn }}</td></tr>
        <tr class="rule"><td class="label">{{ __('Recorded') }}</td><td>{{ $receipt->receivedAt }}</td></tr>
    @else
        <tr class="rule"><td class="label">{{ __('Received') }}</td><td>{{ $receipt->receivedAt }}</td></tr>
    @endif
    @if ($receipt->notes !== null)
        <tr class="rule"><td class="label">{{ __('Notes') }}</td><td>{{ $receipt->notes }}</td></tr>
    @endif
</table>

@if ($receipt->shares !== [])
    <div class="heading gap-24">{{ __('This payment covers') }}</div>
    <table class="gap-8">
        <thead>
            <tr class="rule">
                <th>{{ __('Property') }}</th>
                <th style="width: 20%;">{{ __('Reservation') }}</th>
                <th style="width: 27%;">{{ __('Stay') }}</th>
                <th class="num" style="width: 20%;">{{ __('Amount') }}</th>
            </tr>
        </thead>
        @foreach ($receipt->shares as $share)
            <tr class="rule">
                <td>{{ $share->propertyName }}</td>
                <td class="nowrap">{{ $share->reservationReference }}</td>
                <td>{{ $share->stay }}</td>
                <td class="num">{{ number_format((float) $share->amount, 2) }}</td>
            </tr>
        @endforeach
    </table>
@endif

<table class="gap-24">
    <tr class="rule"><td>{{ __('Amount paid') }}</td><td class="num">{{ $money($receipt->amountPaid) }}</td></tr>
    @if ($receipt->surcharge !== null)
        <tr class="rule"><td>{{ __('Surcharge') }}</td><td class="num">{{ $money($receipt->surcharge) }}</td></tr>
        <tr class="rule"><td>{{ __('Tax on surcharge') }}</td><td class="num">{{ $money($receipt->surchargeTax ?? '0') }}</td></tr>
    @endif
    <tr class="total"><td>{{ __('Total collected') }}</td><td class="num">{{ $money($receipt->total) }}</td></tr>
</table>

<p class="gap-24 small muted">{{ __('Received by :name', ['name' => $receipt->receivedBy]) }}</p>
