<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Owner statement') }} {{ $statement->month }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; line-height: 1.45; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 8px; margin-bottom: 12px; }
        .title { font-size: 18px; font-weight: bold; }
        .muted { color: #4b5563; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 5px 4px; text-align: left; }
        .right { text-align: right; }
        .total td { font-weight: bold; }
        .void { color: #b91c1c; font-weight: bold; font-size: 14px; }
        .unit { margin-top: 14px; page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $statement->propertyName }} ({{ $propertyCode }})</div>
        <div>{{ __('Owner statement') }} · {{ \Carbon\CarbonImmutable::parse($statement->month.'-01')->format('F Y') }}</div>
        <div class="muted">{{ $statement->ownerName }} · {{ __('Revision :n', ['n' => $revision]) }} · {{ __('Issued :date', ['date' => $issuedOn]) }} · {{ $statement->revenueBase->label() }}</div>
        @if ($status === 'voided')
            <div class="void">{{ __('VOIDED. This statement was withdrawn and is not valid.') }}</div>
        @elseif ($status === 'superseded')
            <div class="muted">{{ __('Replaced by a later revision.') }}</div>
        @endif
    </div>

    @foreach ($statement->lines as $line)
        <div class="unit">
            <strong>{{ $line->roomNumber }} · {{ $line->roomTypeName }}</strong>
            <span class="muted">{{ $line->ownedFrom }} – {{ $line->ownedTo }} · {{ $line->nights }} {{ __('nights') }}</span>
            <table>
                <tr><td>{{ __('Revenue') }}</td><td class="right">{{ $statement->currency }} {{ $line->revenue }}</td></tr>
                @foreach ($line->costs as $cost)
                    <tr><td>{{ $cost->name }}</td><td class="right">{{ $cost->amount }}</td></tr>
                @endforeach
                <tr><td>{{ __('Costs') }}</td><td class="right">{{ $line->costsTotal }}</td></tr>
                <tr><td>{{ __('Distributable') }}</td><td class="right">{{ $line->net }}</td></tr>
                <tr class="total"><td>{{ str_starts_with($line->ownerAmount, '-') ? __('Due from owner') : __('Owner amount') }} ({{ $line->sharePercent }}%)</td><td class="right">{{ ltrim($line->ownerAmount, '-') }}</td></tr>
            </table>
        </div>
    @endforeach

    <table class="unit">
        <tr><td>{{ __('Revenue') }}</td><td class="right">{{ $statement->currency }} {{ $statement->revenue }}</td></tr>
        <tr><td>{{ __('Costs') }}</td><td class="right">{{ $statement->costs }}</td></tr>
        <tr><td>{{ __('Distributable') }}</td><td class="right">{{ $statement->net }}</td></tr>
        <tr class="total"><td>{{ str_starts_with($statement->ownerAmount, '-') ? __('Due from owner') : __('Owner amount') }}</td><td class="right">{{ $statement->currency }} {{ ltrim($statement->ownerAmount, '-') }}</td></tr>
    </table>
</body>
</html>
