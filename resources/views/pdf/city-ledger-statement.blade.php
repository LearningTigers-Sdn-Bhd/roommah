<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $statement->from }} — {{ $statement->to }}</title>
    <style>
        body { font-family: {{ $style['fontFamily'] }}; font-size: {{ $style['fontSize'] }}; color: #111827; line-height: 1.45; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 18px; font-weight: bold; }
        .meta { color: #4b5563; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; text-align: left; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $propertyName }} — {{ $title }}</div>
        <div class="meta">{{ $company['name'] }} · {{ $statement->from }} to {{ $statement->to }}</div>
    </div>

    @if($company['lines'] !== [])
        <p class="meta">{{ implode(', ', $company['lines']) }}</p>
    @endif

    <table>
        <tbody>
            <tr><td>Opening balance</td><td class="right">{{ $currency }} {{ $statement->openingBalance }}</td></tr>
            @foreach($statement->lines as $line)
                <tr>
                    <td>{{ $line->date }} · {{ $line->label }} {{ $line->number }}@if($line->description !== '') · {{ $line->description }}@endif</td>
                    <td class="right">{{ $currency }} {{ $line->amount }}</td>
                    <td class="right">{{ $currency }} {{ $line->balance }}</td>
                </tr>
            @endforeach
            <tr><td><strong>Closing balance</strong></td><td></td><td class="right"><strong>{{ $currency }} {{ $statement->closingBalance }}</strong></td></tr>
        </tbody>
    </table>

    <p class="meta">A credit shows as a negative closing balance. Unapplied payments are shown in the aging credit column.</p>
</body>
</html>
