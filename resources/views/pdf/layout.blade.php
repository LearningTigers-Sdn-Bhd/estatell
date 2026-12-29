{{--
    The shared PDF layout. dompdf has no flex or grid, so every layout is a table. Tokens: spacing in steps of 4pt,
    rules of 0.5pt (light) and 1pt (strong). See docs/design-system/11-accessibility-performance-pdfs.md.

    A view rendered through PrintedPdf gets `$print` (App\Services\Property\PrintLayout): the property's font style,
    font size, table style and footer. Each font-family list ends with Noto Sans SC and Noto Sans TC, so Chinese text prints in every
    style. Views without it (the sign-in slips) keep DejaVu Sans at 9pt and no footer.
--}}
@php
    /** @var \App\Services\Property\PrintLayout|null $print */
    $print ??= null;
    $body = $print?->fontSize->points() ?? 9.0;
    $bodyFamily = $print !== null ? \App\Enums\PdfFont::stack($print->font->bodyFamily()) : "'DejaVu Sans', sans-serif";
    // Without a print style the headings inherit the body font, which is DejaVu Sans.
    $headingFamily = $print !== null ? 'font-family: '.\App\Enums\PdfFont::stack($print->font->headingFamily()).';' : '';
    // Rows with `.rule` are table rows; the table style draws their borders and tints. Views without a print style stay Minimal.
    $tableStyle = $print?->tableStyle ?? \App\Enums\PdfTableStyle::Minimal;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @foreach ($print?->font->fontFaces() ?? [] as $face)
            @font-face { font-family: '{{ $face['family'] }}'; font-style: normal; font-weight: {{ $face['weight'] }}; src: url('{{ $face['file'] }}') format('truetype'); }
        @endforeach
        @page { margin: 32pt 40pt {{ $print?->footerText !== null ? 72 : 32 }}pt 40pt; }
        body { font-family: {!! $bodyFamily !!}; font-size: {{ $body }}pt; line-height: 1.4; color: #1a1a1a; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4pt 4pt 4pt 0; vertical-align: top; text-align: left; }
        td:last-child, th:last-child { padding-right: 0; }
        th { font-weight: bold; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        .nowrap { white-space: nowrap; }
        .muted { color: #6b6b6b; }
        .small { font-size: {{ $body - 1 }}pt; }
        .title { {!! $headingFamily !!} font-size: {{ $body + 7 }}pt; font-weight: bold; line-height: 1.2; margin-bottom: 4pt; }
        .heading { {!! $headingFamily !!} font-size: {{ $body + 2 }}pt; font-weight: bold; line-height: 1.2; page-break-after: avoid; }
        .label { width: 32%; color: #6b6b6b; }
        .gap-8 { margin-top: 8pt; }
        .gap-16 { margin-top: 16pt; }
        .gap-24 { margin-top: 24pt; }
        .rule td, .rule th { border-bottom: 0.5pt solid #c8c8c8; }
        .total td { border-top: 1pt solid #1a1a1a; font-weight: bold; padding-top: 8pt; }
        .info-strip { table-layout: fixed; }
        .info-strip td { padding-right: 12pt; }
        .info-strip td:last-child { padding-right: 0; }
        .info-strip td > .small:first-child { margin-bottom: 4pt; }
        .letterhead { border-bottom: 1pt solid #1a1a1a; }
        .letterhead td { padding-top: 0; padding-bottom: 12pt; }
        .letterhead .heading { margin-bottom: 4pt; }
        .letterhead .property-details { padding-right: 16pt; }
        .letterhead .document-heading { width: 40%; text-align: right; white-space: normal; }
        .letterhead .logo { width: 1pt; padding-right: 12pt; white-space: nowrap; }
        .letterhead .logo img { max-width: 72pt; max-height: 48pt; }
        .letterhead.compact td { padding-bottom: 6pt; vertical-align: middle; }
        .letterhead.compact .heading { margin-bottom: 0; }
        .letterhead.compact .logo img { max-width: 48pt; max-height: 24pt; }
        .page-footer { position: fixed; left: 0; right: 0; bottom: -48pt; text-align: center; font-size: {{ $body - 1 }}pt; line-height: 1.3; color: #6b6b6b; }
        @if ($tableStyle !== \App\Enums\PdfTableStyle::Minimal)
            {{-- Text keeps 4pt off a border or a tint on both sides. The letterhead and the info strip are layout tables and keep their spacing. --}}
            td, th, td:last-child, th:last-child { padding-left: 4pt; padding-right: 4pt; }
            .letterhead td, .info-strip td { padding-left: 0; }
            .letterhead td:last-child, .info-strip td:last-child { padding-right: 0; }
            .letterhead .property-details { padding-right: 16pt; }
            .info-strip td { padding-right: 12pt; }
        @endif
        @if ($tableStyle === \App\Enums\PdfTableStyle::Lined)
            .rule td, .rule th { border: 0.5pt solid #c8c8c8; }
            .total td { border: 0.5pt solid #c8c8c8; border-top: 1pt solid #1a1a1a; }
            {{-- A tax row of a customer document (`.sum`) is boxed like the lines, so the whole table is outlined. --}}
            .sum td { border: 0.5pt solid #c8c8c8; }
            .total.sum td { border-top: 1pt solid #1a1a1a; }
        @elseif ($tableStyle === \App\Enums\PdfTableStyle::Shaded)
            .rule th, .total td { background-color: #ececec; }
            tr.rule:nth-child(even) td { background-color: #f6f6f6; }
        @endif
        {{-- The tax columns of a proforma, and its totals block: eight columns fit A4 in small text with wrapping headings. --}}
        .tax-columns td { font-size: {{ $body - 1 }}pt; }
        .tax-columns thead .num { white-space: normal; }
        .totals td { padding-top: 1pt; padding-bottom: 1pt; line-height: 1.2; }
        .totals .total td { padding-top: 3pt; }
        .totals .total.sum td { border-top: 1pt solid #1a1a1a; }
        @if ($guestDocument ?? false)
            body { color: #2d3020; line-height: 1.5; }
            .title { color: #414723; font-size: {{ $body + 12 }}pt; }
            .heading { color: #414723; }
            .letterhead { border-bottom-color: #414723; }
            .letterhead .property-details .heading { font-size: {{ $body + 5 }}pt; }
            .letterhead td { padding-bottom: 16pt; }
            .info-strip { background-color: #f5f2e8; }
            .info-strip td, .info-strip td:last-child { padding: 12pt; }
            .rule td, .rule th { padding-top: 8pt; padding-bottom: 8pt; border-bottom-color: #deded2; }
            .total td, .total td:last-child { background-color: #f5f2e8; border-top-color: #414723; padding: 8pt; }
        @endif
    </style>
    @stack('head')
</head>
<body>
    @if ($print?->footerText !== null)
        <div class="page-footer">{{ $print->footerText }}</div>
    @endif
    @yield('content')
</body>
</html>
