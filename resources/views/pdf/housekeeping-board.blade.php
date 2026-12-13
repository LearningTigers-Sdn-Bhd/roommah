<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111827; }
        h1 { margin: 0 0 4px; font-size: 15px; }
        .meta { color: #4b5563; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $propertyName }} — Housekeeping Task Sheet</h1>
    <div class="meta">
        Business Date: {{ $date }} |
        Total: {{ $counts['total'] }} |
        Dirty: {{ $counts['dirty'] }} |
        Clean: {{ $counts['clean'] }} |
        Inspected: {{ $counts['inspected'] }} |
        Blocked: {{ $counts['out_of_service'] }}
    </div>

    <table>
        <thead>
            <tr>
                <th>Room</th>
                <th>Type</th>
                <th>Status</th>
                <th>Stay</th>
                <th>Guest / Pax</th>
                <th>Assignee</th>
                <th>Flags</th>
                <th>Remark</th>
                <th>IN / OUT</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rooms as $room)
                <tr>
                    <td>{{ $room['number'] }}</td>
                    <td>{{ $room['room_type_name'] }}</td>
                    <td>{{ strtoupper(str_replace('_', ' ', (string) $room['status'])) }}</td>
                    <td>{{ strtoupper(str_replace('_', ' ', (string) $room['stay'])) }}</td>
                    <td>
                        {{ $room['guest_name'] ?? '—' }}
                        @if(($room['adults'] ?? 0) > 0 || ($room['children'] ?? 0) > 0)
                            ({{ $room['adults'] }}A{{ ($room['children'] ?? 0) > 0 ? ', '.$room['children'].'C' : '' }})
                        @endif
                    </td>
                    <td>{{ $room['assignee_name'] ?? '—' }}</td>
                    <td>
                        @php
                            $flags = array_filter([
                                !empty($room['is_priority']) ? 'PRIORITY' : null,
                                !empty($room['do_not_disturb']) ? 'DND' : null,
                                !empty($room['needs_maintenance']) ? 'MAINT' : null,
                            ]);
                        @endphp
                        {{ $flags !== [] ? implode(', ', $flags) : '—' }}
                    </td>
                    <td>{{ $room['remark'] ?? '—' }}</td>
                    <td>
                        @if(!empty($room['cleanings']))
                            @php $latest = end($room['cleanings']); @endphp
                            {{ $latest['started_at'] ?? '' }} / {{ $latest['finished_at'] ?? 'In progress' }}
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
