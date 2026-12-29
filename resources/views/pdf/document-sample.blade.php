@extends('pdf.layout')

@php
    /** @var \App\Services\Property\PrintLayout $print */
    /** @var \App\Services\Folio\DocumentLineGroups $groups */
    /** @var \Brick\Money\Currency $currency */
    /** @var string $title */
    /** @var bool $notTaxInvoice */
    /** @var bool $words */
    /** @var bool $showCancellationPolicy */
    /** @var list<string> $bankAccounts */
    /** @var string|null $paymentNotes */
    /** @var list<string> $billToLines */
    $billToLines ??= [];
    $strip = [
        __('Bill to') => 'Acme Travel Sdn Bhd',
        __('Stay') => '12–15 Oct 2026',
        __('Guests') => __(':count adults', ['count' => 2]),
        __('Rooms') => '2',
    ];
@endphp

@section('title', __('Sample :document', ['document' => $title]))

@includeWhen($groups->amountColumns !== null, 'pdf.partials.proforma-styles')

@section('content')
    @component('pdf.partials.letterhead', ['print' => $print])
        <div class="title">{{ $title }}</div>
        <div class="small muted">{{ __('Sample') }}</div>
        @if ($notTaxInvoice)
            <div class="small muted">{{ __('Not a tax invoice') }}</div>
        @endif
    @endcomponent

    <table class="gap-16 info-strip">
        <tr>
            @foreach (array_filter($strip, filled(...)) as $label => $value)
                <td>
                    <div class="small muted">{{ $label }}</div>
                    <div>{{ $value }}</div>
                    @if ($label === __('Bill to'))
                        @foreach ($billToLines as $line)
                            <div class="small">{{ $line }}</div>
                        @endforeach
                    @endif
                </td>
            @endforeach
        </tr>
    </table>

    @if ($groups->amountColumns !== null)
        @include('pdf.partials.proforma-charges', ['groups' => $groups])
        @include('pdf.partials.proforma-totals', [
            'totals' => \App\Services\Folio\DocumentTotals::of([$groups], $groups->total),
            'code' => $currency->getCurrencyCode(),
            'words' => $words ? app(\App\Services\Property\AmountInWords::class)->for($groups->total, $currency) : null,
        ])
    @else
        @include('pdf.partials.document-lines', ['groups' => $groups, 'currency' => $currency, 'words' => $words])
    @endif

    @if ($showCancellationPolicy)
        <div class="heading gap-24">{{ __('Cancellation policy') }}</div>
        <div class="small">{{ __('Free cancellation until 2 days before arrival. After that, one night is charged.') }}</div>
    @endif

    @include('pdf.partials.payment-details', ['bankAccounts' => $bankAccounts, 'notes' => $paymentNotes])
@endsection
