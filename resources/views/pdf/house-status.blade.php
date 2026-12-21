@php
    $colours = ['out' => '#dc2626', 'move_out' => '#dc2626', 'in' => '#111827', 'move_in' => '#111827', 'occ' => '#2563eb', 'management' => '#7e22ce'];
    $groups = collect($rows)->groupBy('groupKey');
    $perLine = 10;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $propertyName }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #111827; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        .dates { color: #4b5563; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        .hs > tbody > tr > td { border: 1px solid #d1d5db; vertical-align: middle; }
        .group { width: 13%; text-align: center; font-size: 10px; font-weight: bold; padding: 4px; }
        .sum { width: 9%; text-align: center; padding: 3px; }
        .tiles td { border: none; border-right: 1px solid #e5e7eb; width: 10%; text-align: center; padding: 3px 1px; vertical-align: top; }
        .room { font-size: 13px; font-weight: bold; }
        .small { font-size: 6.5px; text-transform: uppercase; }
        .struck { text-decoration: line-through; }
        .items { margin-top: 12px; }
        .items th, .items td { border: 1px solid #d1d5db; padding: 3px 4px; text-align: left; }
        .items th { background: #f3f4f6; }
    </style>
</head>
<body>
    <h1>{{ $propertyName }} - {{ $title }}</h1>
    <div class="dates">{{ $dates }}</div>
    <table class="hs">
        <tbody>
            @forelse ($groups as $tiles)
                @php
                    $first = $tiles->first();
                    $colour = $first->warning ? '#b45309' : $colours[$first->kind];
                    $counted = $tiles->where('kind', '!=', 'move_out');
                    $roomCount = $tiles->pluck('roomId')->filter()->unique()->count();
                @endphp
                <tr>
                    <td class="group" style="color: {{ $colour }}">{{ mb_strtoupper($first->group) }}</td>
                    <td>
                        <table class="tiles">
                            @foreach ($tiles->chunk($perLine) as $line)
                                <tr>
                                    @foreach ($line as $tile)
                                        <td style="color: {{ $colours[$tile->kind] }}">
                                            <div>{{ $tile->pax > 0 ? 'X'.$tile->pax : '' }}</div>
                                            <div class="small">{{ $tile->label }}</div>
                                            <div class="room{{ $tile->checkedOut ? ' struck' : '' }}">{{ $tile->room }}</div>
                                            @foreach ($tile->exportFlags() as $flag)
                                                <div class="small">{{ $flag }}</div>
                                            @endforeach
                                            @if ($tile->cleaning !== null)
                                                <div class="small">{{ $tile->cleaning->text() }}</div>
                                            @endif
                                            @if ($tile->remark !== '')
                                                <div class="small">{{ \Illuminate\Support\Str::limit($tile->remark, 24) }}</div>
                                            @endif
                                        </td>
                                    @endforeach
                                    @for ($empty = $line->count(); $empty < $perLine; $empty++)
                                        <td></td>
                                    @endfor
                                </tr>
                            @endforeach
                        </table>
                    </td>
                    <td class="sum" style="color: {{ $colour }}">{{ $counted->sum('pax') }} pax<br>{{ $roomCount }} {{ $roomCount === 1 ? 'room' : 'rooms' }}</td>
                </tr>
            @empty
                <tr><td style="padding: 6px">{{ __('No rooms on this date.') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="items">
        <thead>
            <tr><th style="width: 12%">{{ __('Room no') }}</th><th>{{ __('Extra amenities / remark') }}</th><th style="width: 8%">{{ __('Qty') }}</th><th style="width: 25%">{{ __('Runner') }}</th></tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                <tr><td>{{ $item->cells()['room'] }}</td><td>{{ $item->cells()['item'] }} · {{ $item->cells()['action'] }}</td><td>{{ $item->cells()['quantity'] }}</td><td></td></tr>
            @empty
                <tr><td>&nbsp;</td><td></td><td></td><td></td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
