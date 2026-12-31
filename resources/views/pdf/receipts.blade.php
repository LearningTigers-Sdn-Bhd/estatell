@extends('pdf.layout')

@php
    /** @var list<\App\Services\Payments\ReceiptDocument> $receipts */
    /** @var list<\App\Services\Property\PrintLayout> $letterheads */
@endphp

@section('title', __('Receipts'))

@section('content')
    @foreach ($receipts as $receipt)
        <div @if (! $loop->first) style="page-break-before: always;" @endif>
            @include('pdf.partials.receipt-body', ['receipt' => $receipt, 'print' => $letterheads[$loop->index] ?? $print])
        </div>
    @endforeach
@endsection
