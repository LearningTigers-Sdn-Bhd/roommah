<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Reservations - {{ $propertyName }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111827; }
        h1 { font-size: 15px; margin-bottom: 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #d1d5db; padding: 4px; text-align: left; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <h1>{{ $propertyName }} — Reservations ({{ $from }} to {{ $to }})</h1>
    <table>
        <thead>
            <tr>
                <th>Reference</th>
                <th>Status</th>
                <th>Booker</th>
                <th>Arrival</th>
                <th>Departure</th>
                <th class="right">Room Total ({{ $currency }})</th>
                <th class="right">Paid</th>
                <th class="right">Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td>{{ $item->reference }}</td>
                    <td>{{ $item->status }}</td>
                    <td>{{ $item->bookerName ?? '—' }}</td>
                    <td>{{ $item->firstArrival }}</td>
                    <td>{{ $item->lastDeparture }}</td>
                    <td class="right">{{ $item->roomTotal }}</td>
                    <td class="right">{{ $item->paid }}</td>
                    <td class="right">{{ $item->balance }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
