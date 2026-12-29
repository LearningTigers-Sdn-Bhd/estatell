@extends('pdf.layout')

@php
    /** @var \App\Services\Property\PrintLayout $print */
    /** @var \App\Services\Reservations\BookingSummaryDocument $summary */
    /** @var \App\Services\Packages\TripSummaryDocument|null $trip */
    $trip ??= null;
    $money = fn (string $amount): string => number_format((float) $amount, 2);
    $code = $summary->currency->getCurrencyCode();
    // Bill to stands beside the other cells, which print two to a row.
    $billTo = $summary->strip[0] ?? null;
    $cells = array_chunk(array_slice($summary->strip, 1), 2);
    $showPrices = $trip !== null ? $trip->showPrices : $summary->showPrices;
    $payments = $trip !== null ? $trip->payments : $summary->payments;
    $taxNotes = $trip !== null ? $trip->taxNotes : $summary->taxNotes;
    $balanceDue = $trip !== null ? $trip->balanceDue : $summary->balanceDue;
    $balanceInWords = $trip !== null ? $trip->balanceInWords : $summary->balanceInWords;
    $credit = $balanceDue !== null && \Brick\Math\BigDecimal::of($balanceDue)->isNegative();
    $balance = $balanceDue === null ? [] : [[$credit ? __('Credit') : __('Balance due'), ltrim($balanceDue, '-')]];
    // With no payments the balance follows the total in the same table; with payments it closes the Payments table.
    $closing = $payments === [] ? $balance : [];
    $totals = $trip !== null ? $trip->totals : $summary->totals;
    $charged = $trip !== null ? array_values(array_filter($trip->parts, fn ($part): bool => $part->hasCharges())) : [];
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

    @if ($billTo !== null)
        <table class="gap-16 info-strip">
            <tr>
                <td style="width: 42%;">
                    <div class="small muted">{{ $billTo['label'] }}</div>
                    <div>{{ $billTo['value'] }}</div>
                    @foreach ($billTo['lines'] as $line)
                        <div class="small">{{ $line }}</div>
                    @endforeach
                </td>
                <td style="padding: 0;">
                    <table style="table-layout: fixed;">
                        @foreach ($cells as $pair)
                            <tr>
                                @foreach ([0, 1] as $index)
                                    <td style="width: 50%;">
                                        @if (isset($pair[$index]))
                                            <div class="small muted">{{ $pair[$index]['label'] }}</div>
                                            <div>{{ $pair[$index]['value'] }}</div>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        </table>
    @endif

    @if ($trip !== null || $summary->rooms !== [])
        <div class="heading gap-16">{{ $trip !== null ? __('Your trip') : __($summary->roomsHeading) }}</div>
        <table class="gap-8">
            <thead>
                <tr class="rule">
                    @foreach ($trip !== null ? ['Date', 'Stay', 'Guest', 'Pax'] : $summary->roomColumns as $column)
                        <td class="small muted" style="width: {{ [17, 41, 26, 16][$loop->index] }}%;">{{ __($column) }}</td>
                    @endforeach
                </tr>
            </thead>
            @foreach ($trip !== null ? $trip->parts : [] as $part)
                @php
                    // One room shares the row of its lodge, so the guest and pax line up with the name. Several rooms follow in rows of their own.
                    $only = count($part->rooms) === 1 ? $part->rooms[0] : null;
                    $more = $only === null ? $part->rooms : [];
                @endphp
                <tr @class(['rule' => $more === []])>
                    <td class="muted nowrap">{{ \App\Services\Folio\DateRange::short($part->arrival, $part->departure) }}</td>
                    <td>
                        <strong>{{ $part->name }}</strong>
                        @if ($part->stamp !== null) <span style="color: #b3261e;">{{ $part->stamp }}</span> @endif
                        @if ($only !== null)
                            <div>{{ $only->name }}</div>
                            @if ($only->note !== null)<div class="small muted">{{ $only->note }}</div>@endif
                        @endif
                        @if ($part->reference !== null || $part->confirmationNumber !== null)
                            <div class="small muted">{{ $part->reference ?? __('Conf. :number', ['number' => $part->confirmationNumber]) }}</div>
                        @endif
                        @if ($trip->showPrices && $part->isPartner)
                            <div class="small muted">{{ __('Included in the package price') }}</div>
                        @endif
                    </td>
                    <td>{{ $only?->detail }}</td>
                    <td>{{ $only?->quantity }}</td>
                </tr>
                @foreach ($more as $room)
                    <tr @class(['rule' => $loop->last])>
                        <td class="muted nowrap" style="padding-top: 0;">{{ $room->ownDates ? $room->dates : '' }}</td>
                        <td style="padding-top: 0;">{{ $room->name }}@if ($room->note !== null)<div class="small muted">{{ $room->note }}</div>@endif</td>
                        <td style="padding-top: 0;">{{ $room->detail }}</td>
                        <td style="padding-top: 0;">{{ $room->quantity }}</td>
                    </tr>
                @endforeach
            @endforeach
            @foreach ($trip === null ? $summary->rooms : [] as $room)
                <tr class="rule">
                    <td class="muted nowrap">{{ $room->dates }}</td>
                    <td>{{ $room->name }}@if ($room->note !== null)<div class="small muted">{{ $room->note }}</div>@endif</td>
                    <td>{{ $room->detail }}</td>
                    <td>{{ $room->quantity }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($showPrices)
        <div class="heading gap-16">{{ __('Charges') }}</div>
        @if ($trip !== null && count($charged) > 1)
            @foreach ($charged as $part)
                <div class="gap-16"><strong>{{ $part->name }}</strong></div>
                @include('pdf.partials.proforma-charges', ['groups' => $part->lines, 'currency' => $summary->currency, 'totals' => [[__('Subtotal'), $part->lines->total]]])
            @endforeach
            @if ($totals === null)
                <table class="gap-16">
                    @foreach ([[__('Trip total'), $trip->total], ...$closing] as [$label, $amount])
                        <tr class="total sum">
                            <td class="num">{{ $label }}</td>
                            <td class="num" style="width: 20%;">{{ $money($amount) }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif
        @elseif ($charged !== [])
            @include('pdf.partials.proforma-charges', ['groups' => $charged[0]->lines, 'currency' => $summary->currency, 'totals' => [[__('Trip total'), $trip->total], ...$closing]])
        @elseif ($trip === null && $summary->hasCharges())
            @include('pdf.partials.proforma-charges', ['groups' => $summary->lines, 'currency' => $summary->currency, 'totals' => [[__('Total'), $summary->lines->total], ...$closing]])
        @else
            <div class="small muted">{{ __('No charges') }}</div>
        @endif

        @if ($totals !== null)
            @include('pdf.partials.proforma-totals', ['totals' => $totals, 'code' => $code, 'words' => $balanceInWords])
        @endif

        @foreach ($taxNotes as $note)
            <div class="small muted @if ($loop->first) gap-8 @endif">{{ $note }}</div>
        @endforeach

        @if ($payments !== [])
            <div class="heading gap-16">{{ __('Payments') }}</div>
            <table class="gap-8">
                <thead>
                    <tr class="rule">
                        <td class="small muted" style="width: 17%;">{{ __('Date') }}</td>
                        <td class="small muted" style="width: 17%;">{{ __('Receipt') }}</td>
                        <td class="small muted">{{ __('Payment') }}</td>
                        <td class="small muted num" style="width: 20%;">{{ __('Amount (:currency)', ['currency' => $code]) }}</td>
                    </tr>
                </thead>
                @foreach ($payments as $payment)
                    <tr class="rule">
                        <td class="muted nowrap">{{ $payment->date->format('j M') }}</td>
                        <td class="nowrap">{{ $payment->receiptNumber }}</td>
                        <td>{{ $payment->text }}</td>
                        <td class="num">{{ \Brick\Math\BigDecimal::of($payment->amount)->isNegative() ? '('.$money(ltrim($payment->amount, '-')).')' : $money($payment->amount) }}</td>
                    </tr>
                @endforeach
                @foreach ($totals !== null ? [] : $balance as [$label, $amount])
                    <tr class="total sum">
                        <td colspan="3" class="num">{{ $label }}</td>
                        <td class="num">{{ $money($amount) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        @if ($balanceInWords !== null && $totals === null)
            <div class="small muted gap-8">{{ $balanceInWords }}</div>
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
