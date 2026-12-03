@extends('pdf.layout')

@php
    /** @var \App\Services\Property\PrintLayout $print */
    /** @var \App\Services\Reservations\ConfirmationLetterDocument $letter */
@endphp

@section('title', $letter->title.' '.$letter->reference)

@section('content')
    <style>
        .letter-text p { margin: 0 0 8pt 0; }
        .letter-text ul, .letter-text ol { margin: 0 0 8pt 0; padding-left: 14pt; }
        .booking-details { margin: 4pt 0 12pt 0; }
        .booking-details td { padding: 2pt 0; vertical-align: top; }
        .booking-details td.label { width: 20%; }
        .booking-details td.colon { width: 3%; }
    </style>

    @component('pdf.partials.letterhead', ['print' => $print])
        <div class="title">{{ $letter->title }}</div>
        <div>{{ $letter->reference }}</div>
        <div class="small muted">{{ $letter->date->settings(['locale' => $letter->locale->value])->translatedFormat('j F Y') }}</div>
    @endcomponent

    @if ($letter->recipient !== [])
        <div class="gap-16">
            @foreach ($letter->recipient as $line)
                <div @class(['small' => ! $loop->first])>{{ $line }}</div>
            @endforeach
        </div>
    @endif

    @if ($letter->textBefore !== '')
        <div class="letter-text gap-16">{!! $letter->textBefore !!}</div>
    @endif

    @if ($letter->bookingRows !== [])
        <div class="booking-details @if ($letter->textBefore === '') gap-16 @endif">
            <div class="heading">{{ __('Your booking') }}</div>
            <table class="gap-8">
                @foreach ($letter->bookingRows as $row)
                    <tr>
                        <td class="label">{{ $row['label'] }}</td>
                        <td class="colon">:</td>
                        <td>
                            @foreach ($row['lines'] as $line)
                                <div>{{ $line }}</div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    @if ($letter->textAfter !== '')
        <div class="letter-text">{!! $letter->textAfter !!}</div>
    @endif

    @foreach ($letter->footer as $block)
        <div class="heading @if ($loop->first) gap-24 @else gap-16 @endif">{{ $block['heading'] }}</div>
        @foreach ($block['lines'] as $line)
            <div class="small">{!! nl2br(e($line)) !!}</div>
        @endforeach
    @endforeach
@endsection
