{{--
    A proforma has many short sections, so it is set tighter than the other documents: a normal booking fits one page, also
    in large text. See docs/12-reservations/08-booking-summary.md#one-page.
--}}
@push('head')
    <style>
        body { line-height: 1.3; }
        .rule td, .rule th { padding-top: 3pt; padding-bottom: 3pt; }
        .gap-8 { margin-top: 6pt; }
        .gap-16 { margin-top: 12pt; }
        .gap-24 { margin-top: 14pt; }
        @if ($guestDocument ?? false)
            {{-- The guest's copy tints its totals, so every row of the block takes the same sides. --}}
            .totals .total td, .totals .total td:last-child { padding: 3pt 4pt 1pt; }
            .totals td, .totals td:last-child { padding-left: 4pt; padding-right: 4pt; }
        @endif
    </style>
@endpush
