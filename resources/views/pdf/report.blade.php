<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $propertyName }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111827; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        .dates { color: #4b5563; margin-bottom: 6px; }
        .note { color: #4b5563; margin-bottom: 6px; font-style: italic; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th, td { border-bottom: 1px solid #d1d5db; padding: 3px 4px; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .left { text-align: left; }
        .center { text-align: center; }
        .right { text-align: right; }
        tfoot td { font-weight: bold; border-top: 1px solid #6b7280; }
    </style>
</head>
<body>
    <h1>{{ $propertyName }} - {{ $title }}</h1>
    <div class="dates">{{ $dates }}</div>
    @if (! empty($note))
        <div class="note">{{ $note }}</div>
    @endif
    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="{{ $column->align->value }}">{{ $column->heading($currency) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td class="{{ $column->align->value }}">{{ $row->cells()[$column->key] ?? '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        @if ($totals !== null)
            <tfoot>
                <tr>
                    @foreach ($columns as $column)
                        <td class="{{ $column->align->value }}">{{ $totals[$column->key] ?? '' }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
