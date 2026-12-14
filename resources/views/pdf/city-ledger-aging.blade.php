<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $report->asAt }}</title>
    <style>
        body { font-family: {{ $style['fontFamily'] }}; font-size: {{ $style['fontSize'] }}; color: #111827; line-height: 1.45; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 18px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 5px 3px; text-align: left; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $propertyName }} — {{ $title }}</div>
        <div>{{ $report->asAt }}</div>
    </div>

    <table>
        <thead>
            <tr><th>Company</th><th class="right">Current</th><th class="right">1–30</th><th class="right">31–60</th><th class="right">61–90</th><th class="right">Over 90</th><th class="right">Credit</th><th class="right">Total</th></tr>
        </thead>
        <tbody>
            @foreach([...$report->rows, $report->totals] as $row)
                <tr>
                    <td>{{ $row->companyName }}</td>
                    <td class="right">{{ $row->current }}</td>
                    <td class="right">{{ $row->days1to30 }}</td>
                    <td class="right">{{ $row->days31to60 }}</td>
                    <td class="right">{{ $row->days61to90 }}</td>
                    <td class="right">{{ $row->over90 }}</td>
                    <td class="right">{{ $row->credit }}</td>
                    <td class="right">{{ $row->total }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
