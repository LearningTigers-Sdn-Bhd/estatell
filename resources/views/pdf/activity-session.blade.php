@extends('pdf.layout')

@php
    /**
     * The Session Sheet's Print: the same columns as the Sheet's table, landscape, with every column wrapping instead of
     * scrolling. Pax prints "A2 C1" (icons may be missing from the PDF fonts). See
     * docs/33-facilities/07-activities.md#session-sheet.
     *
     * @var string $title
     * @var string $description
     * @var string|null $guide
     * @var string|null $boat
     * @var \App\Data\Facilities\ActivitySessionData $session
     */
    $stay = function (?string $from, ?string $to): string {
        if ($from === null || $to === null) {
            return '-';
        }

        $start = \Carbon\CarbonImmutable::parse($from);
        $end = \Carbon\CarbonImmutable::parse($to);

        if ($from === $to) {
            return $end->format('j M');
        }

        return ($start->format('Y-m') === $end->format('Y-m') ? $start->format('j') : $start->format('j M')).' – '.$end->format('j M');
    };
    $adults = array_sum(array_map(fn ($row): int => $row->adults, $session->rows));
    $children = array_sum(array_map(fn ($row): int => $row->children, $session->rows));
@endphp

@section('title', $title)

@push('head')
    <style>
        table.session { table-layout: fixed; }
        table.session th, table.session td { padding-right: 8pt; }
        .crew td { padding: 0 16pt 0 0; white-space: nowrap; }
    </style>
@endpush

@section('content')
    <table>
        <tr>
            <td>
                <div class="title">{{ $title }}</div>
                <div class="{{ $session->slot->booked > $session->slot->capacity ? '' : 'muted' }}">{{ $description }}</div>
            </td>
            @if ($guide !== null || $boat !== null)
                <td class="nowrap" style="width: 1pt; text-align: right;">
                    @if ($guide !== null)<div>{{ __('Guide') }}: {{ $guide }}</div>@endif
                    @if ($boat !== null)<div>{{ __('Boat') }}: {{ $boat }}</div>@endif
                </td>
            @endif
        </tr>
    </table>

    @if ($session->rows === [])
        <p class="gap-16 muted">{{ __('No one has booked this session yet.') }}</p>
    @else
        <table class="session gap-16">
            <colgroup>
                <col style="width: 15%"><col style="width: 9%"><col style="width: 17%"><col style="width: 6%">
                <col style="width: 12%"><col style="width: 10%"><col style="width: 21%"><col style="width: 10%">
            </colgroup>
            <thead>
                <tr class="rule">
                    <th>{{ __('Booking') }}</th>
                    <th>{{ __('Type') }}</th>
                    <th>{{ __('Party') }}</th>
                    <th>{{ __('Pax') }}</th>
                    <th>{{ __('Phone') }}</th>
                    <th>{{ __('Stay') }}</th>
                    <th>{{ __('Remarks') }}</th>
                    <th>{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($session->rows as $row)
                    <tr class="rule">
                        <td>
                            <strong>{{ $row->owner }}</strong><br>
                            <span class="nowrap muted">{{ $row->bookingNumber }}</span>
                            @if ($row->private)<br>{{ __('Private') }}@endif
                        </td>
                        <td>
                            @if ($row->eventId !== null)
                                {{ __('Non-room') }}
                            @elseif ($row->rooms === null)
                                <span class="muted">{{ __('No room yet') }}</span>
                            @else
                                {{ str_contains($row->rooms, ',') ? __('Rooms') : __('Room') }} {{ $row->rooms }}
                            @endif
                        </td>
                        <td>
                            @foreach (explode(' · ', (string) $row->party) as $person)
                                {{ $person === '' ? '-' : $person }}@if (! $loop->last)<br>@endif
                            @endforeach
                        </td>
                        <td class="nowrap">A{{ $row->adults }} C{{ $row->children }}</td>
                        <td class="nowrap">{{ $row->phone ?? '-' }}</td>
                        <td>
                            <span class="nowrap">{{ $stay($row->stayFrom, $row->stayTo) }}</span>
                            @if ($row->inHouse)<br><span class="muted">{{ __('In house') }}</span>@endif
                        </td>
                        <td>
                            @php
                                $remarks = array_filter([
                                    $row->notes,
                                    $row->eventNotes === null ? null : __('Event').': '.$row->eventNotes,
                                    $row->dietary === null ? null : __('Dietary').': '.$row->dietary,
                                    $row->package === null ? null : __('Package').': '.$row->package,
                                ]);
                            @endphp
                            @forelse ($remarks as $remark)
                                {{ $remark }}@if (! $loop->last)<br>@endif
                            @empty
                                -
                            @endforelse
                        </td>
                        <td class="nowrap">{{ $row->status->label }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tbody>
                <tr class="total">
                    <td colspan="3">{{ __('Total') }}</td>
                    <td class="nowrap">A{{ $adults }} C{{ $children }}</td>
                    <td colspan="4"></td>
                </tr>
            </tbody>
        </table>
    @endif
@endsection
