@extends('pdf.layout')

@php
    /** @var \App\Services\Property\PrintLayout $print */
    /** @var \App\Services\Reservations\BookingSummaryDocument $summary */
    /** @var \App\Services\Packages\TripSummaryDocument|null $trip */
    $trip ??= null;
    $money = fn (string $amount): string => number_format((float) $amount, 2);
    $cells = count($summary->strip);
    $balanceDue = $trip !== null ? $trip->balanceDue : $summary->balanceDue;
    $credit = $balanceDue !== null && \Brick\Math\BigDecimal::of($balanceDue)->isNegative();
@endphp

@section('title', $summary->title.' '.$summary->reference)

@section('content')
    @component('pdf.partials.letterhead', ['print' => $print])
        <div class="title">{{ $summary->title }}</div>
        <div>{{ $summary->reference }}</div>
        <div class="small muted">{{ __('As at :date', ['date' => $summary->asAt->format('j M Y, H:i')]) }}</div>
        <div class="small muted">{{ __('Not a tax invoice') }}</div>
        @if ($summary->stamp !== null)
            <div class="heading" style="margin-top: 6pt; color: #b3261e;">{{ $summary->stamp }}</div>
        @endif
    @endcomponent

    @if ($cells > 0)
        <table class="gap-16 info-strip">
            <tr>
                @foreach ($summary->strip as $cell)
                    <td style="width: {{ 100 / $cells }}%;">
                        <div class="small muted">{{ strtoupper($cell['label']) }}</div>
                        <div>{{ $cell['value'] }}</div>
                        @foreach ($cell['lines'] as $line)
                            <div class="small">{{ $line }}</div>
                        @endforeach
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    @if ($trip !== null)
        <div class="heading gap-16">{{ __('Your trip') }}</div>
        @foreach ($trip->parts as $part)
            <table class="gap-8">
                <tr class="rule">
                    <td><strong>{{ $part->name }}</strong>@if ($part->stamp !== null) <span style="color: #b3261e;">{{ $part->stamp }}</span>@endif</td>
                    <td class="num muted">{{ $part->reference ?? ($part->confirmationNumber !== null ? __('Conf. :number', ['number' => $part->confirmationNumber]) : '') }}</td>
                </tr>
                <tr><td colspan="2" class="small muted">{{ $part->dates }}</td></tr>
                @foreach ($part->rooms as $line)
                    <tr><td colspan="2" class="small">{{ $line }}</td></tr>
                @endforeach
            </table>
            @if ($trip->showPrices && ! $part->isThirdParty)
                @if ($part->isPartner)
                    <div class="small muted">{{ __('Included in the package price') }}</div>
                @elseif ($part->lines !== null && ($part->lines->groups !== [] || $part->lines->taxes !== []))
                    @include('pdf.partials.document-lines', ['groups' => $part->lines, 'currency' => $summary->currency])
                @else
                    <div class="small muted">{{ __('No charges') }}</div>
                @endif
            @endif
        @endforeach

        @if ($trip->showPrices)
            <table class="gap-16">
                <tr class="total sum">
                    <td class="num">{{ __('Trip total :currency', ['currency' => $summary->currency->getCurrencyCode()]) }}</td>
                    <td class="num" style="width: 22%;">{{ $money($trip->total) }}</td>
                </tr>
            </table>

            @foreach ($trip->taxNotes as $note)
                <div class="small muted @if ($loop->first) gap-8 @endif">{{ $note }}</div>
            @endforeach

            @if ($trip->payments !== [])
                <div class="heading gap-16">{{ __('Payments') }}</div>
                <table>
                    @foreach ($trip->payments as $payment)
                        <tr class="rule">
                            <td class="muted nowrap" style="width: 14%;">{{ $payment->date->format('j M') }}</td>
                            <td class="nowrap" style="width: 16%;">{{ $payment->receiptNumber }}</td>
                            <td>{{ $payment->text }}</td>
                            <td class="num" style="width: 22%;">{{ \Brick\Math\BigDecimal::of($payment->amount)->isNegative() ? '('.$money(ltrim($payment->amount, '-')).')' : $money($payment->amount) }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            <table class="gap-8">
                <tr class="total sum">
                    <td class="num">{{ $credit ? __('Credit :currency', ['currency' => $summary->currency->getCurrencyCode()]) : __('Balance due :currency', ['currency' => $summary->currency->getCurrencyCode()]) }}</td>
                    <td class="num" style="width: 22%;">{{ $money(ltrim($trip->balanceDue, '-')) }}</td>
                </tr>
            </table>
            @if ($trip->balanceInWords !== null)
                <div class="small muted gap-8">{{ $trip->balanceInWords }}</div>
            @endif
        @endif
    @else
        @if ($summary->rooms !== [])
            <div class="heading gap-16">{{ __($summary->roomsHeading) }}</div>
            <table>
                @foreach ($summary->rooms as $line)
                    <tr class="rule"><td>{{ $line }}</td></tr>
                @endforeach
            </table>
        @endif

        @if ($summary->showPrices)
            <div class="heading gap-16">{{ __('Charges') }}</div>
            @if ($summary->hasCharges())
                @include('pdf.partials.document-lines', ['groups' => $summary->lines, 'currency' => $summary->currency])
            @else
                <div class="small muted">{{ __('No charges') }}</div>
            @endif

            @foreach ($summary->taxNotes as $note)
                <div class="small muted @if ($loop->first) gap-8 @endif">{{ $note }}</div>
            @endforeach

            @if ($summary->payments !== [])
                <div class="heading gap-16">{{ __('Payments') }}</div>
                <table>
                    @foreach ($summary->payments as $payment)
                        <tr class="rule">
                            <td class="muted nowrap" style="width: 14%;">{{ $payment->date->format('j M') }}</td>
                            <td class="nowrap" style="width: 16%;">{{ $payment->receiptNumber }}</td>
                            <td>{{ $payment->text }}</td>
                            <td class="num" style="width: 22%;">{{ \Brick\Math\BigDecimal::of($payment->amount)->isNegative() ? '('.$money(ltrim($payment->amount, '-')).')' : $money($payment->amount) }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if ($summary->balanceDue !== null)
            <table class="gap-8">
                <tr class="total sum">
                    <td class="num">{{ $credit ? __('Credit :currency', ['currency' => $summary->currency->getCurrencyCode()]) : __('Balance due :currency', ['currency' => $summary->currency->getCurrencyCode()]) }}</td>
                    <td class="num" style="width: 22%;">{{ $money(ltrim($summary->balanceDue, '-')) }}</td>
                </tr>
            </table>
            @endif
            @if ($summary->balanceInWords !== null)
                <div class="small muted gap-8">{{ $summary->balanceInWords }}</div>
            @endif
        @endif
    @endif

    @if ($summary->cancellationPolicy !== [])
        <div class="heading gap-24">{{ __('Cancellation policy') }}</div>
        @foreach ($summary->cancellationPolicy as $text)
            <div class="small">{!! nl2br(e($text)) !!}</div>
        @endforeach
    @endif

    @include('pdf.partials.payment-details', ['bankAccounts' => $summary->bankAccounts, 'notes' => $summary->paymentDetails])
@endsection
