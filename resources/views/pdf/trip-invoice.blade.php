@extends('pdf.layout')

@php
    /** @var \App\Services\Packages\TripInvoiceDocument $invoice */
    $money = fn (string $amount): string => number_format((float) $amount, 2);
    $cells = count($invoice->strip);
    $code = $invoice->currency->getCurrencyCode();
@endphp

@section('title', __('Invoice :number', ['number' => $invoice->invoiceNumber]))

@section('content')
    @component('pdf.partials.letterhead', ['print' => $print])
        <div class="title">{{ __('Invoice') }}</div>
        <div>{{ $invoice->invoiceNumber }}</div>
        <div class="small muted">{{ $invoice->issuedOn->format('j M Y') }}</div>
    @endcomponent

    @if ($cells > 0)
        <table class="gap-16 info-strip">
            <tr>
                @foreach ($invoice->strip as $cell)
                    <td style="width: {{ 100 / $cells }}%;">
                        <div class="small muted">{{ strtoupper($cell['label']) }}</div>
                        @foreach ($cell['lines'] as $line)
                            <div @if (! $loop->first) class="small" @endif>{{ $line }}</div>
                        @endforeach
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    @foreach ($invoice->parts as $part)
        <div class="heading gap-16">{{ strtoupper($part->heading) }}</div>
        @include('pdf.partials.rooms-block', ['rooms' => $part->invoice->rooms])
        @if ($part->invoice->hasCharges())
            @if ($part->invoice->oldSystem !== null)
                @include('pdf.partials.document-lines', ['groups' => $part->invoice->oldSystem, 'currency' => $invoice->currency, 'totalLabel' => __('Old system subtotal :currency', ['currency' => $code])])
            @endif
            @if ($part->invoice->lines->groups !== [] || $part->invoice->lines->taxes !== [])
                @include('pdf.partials.document-lines', ['groups' => $part->invoice->lines, 'currency' => $invoice->currency, 'totalLabel' => __('Subtotal :currency', ['currency' => $code])])
            @endif
        @else
            <div class="small muted">{{ __('No charges') }}</div>
        @endif
    @endforeach

    <table class="gap-16">
        <tr class="total sum">
            <td class="num">{{ __('Trip total :currency', ['currency' => $code]) }}</td>
            <td class="num" style="width: 22%;">{{ $money($invoice->total) }}</td>
        </tr>
    </table>

    @foreach ($invoice->taxNotes as $note)
        <div class="small muted @if ($loop->first) gap-8 @endif">{{ $note }}</div>
    @endforeach

    @if ($invoice->payments !== [])
        <div class="heading gap-16">{{ __('Payments') }}</div>
        <table>
            @foreach ($invoice->payments as $payment)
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
            <td class="num">{{ __('Balance :currency', ['currency' => $code]) }}</td>
            <td class="num" style="width: 22%;">{{ $money($invoice->balance) }}</td>
        </tr>
    </table>

    @if ($invoice->totalInWords !== null)
        <div class="small muted gap-8">{{ $invoice->totalInWords }}</div>
    @endif

    @if ($invoice->showSignatureLines)
        <table class="gap-24">
            <tr>
                <td style="width: 50%; padding-top: 32pt;">{{ __('Guest') }} ____________________</td>
                <td style="width: 50%; padding-top: 32pt;">{{ __('Cashier') }} ____________________</td>
            </tr>
        </table>
    @endif
@endsection
