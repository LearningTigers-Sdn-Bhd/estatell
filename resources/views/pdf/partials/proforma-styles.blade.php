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
    </style>
@endpush
