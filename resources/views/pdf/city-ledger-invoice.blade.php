<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $number }}</title>
    <style>
        body { font-family: {{ $style['fontFamily'] }}; font-size: {{ $style['fontSize'] }}; color: #111827; line-height: 1.45; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 18px; font-weight: bold; }
        .meta { color: #4b5563; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; text-align: left; }
        .right { text-align: right; }
        .void { color: #b91c1c; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $propertyName }} — {{ $title }} {{ $number }}</div>
        <div class="meta">
            Issued {{ $issuedOn }}@if($dueOn) · Due {{ $dueOn }}@endif
            @if($status === 'void') · <span class="void">VOID</span>@endif
        </div>
        @if($propertyAddress !== '')
            <div class="meta">{{ $propertyAddress }}</div>
        @endif
    </div>

    <p>
        <strong>Bill to:</strong> {{ $company['name'] }}
        @if($company['brn']) · BRN {{ $company['brn'] }}@endif
        @if($company['tin']) · TIN {{ $company['tin'] }}@endif
        @if($company['sst']) · SST {{ $company['sst'] }}@endif
    </p>
    @if($company['lines'] !== [])
        <p class="meta">{{ implode(', ', $company['lines']) }}@if($company['country']) · {{ $company['country'] }}@endif</p>
    @endif

    @if($reason)
        <p><strong>Reason:</strong> {{ $reason }}</p>
    @endif

    <table>
        <thead><tr><th>Description</th><th class="right">Amount</th></tr></thead>
        <tbody>
            @foreach($lines as $line)
                <tr><td>{{ $line['description'] }}</td><td class="right">{{ $currency }} {{ $line['amount'] }}</td></tr>
            @endforeach
        </tbody>
    </table>

    @if($paid !== [])
        <p><strong>Paid at the hotel</strong></p>
        <table>
            @foreach($paid as $payment)
                <tr><td>{{ $payment['date'] }} {{ $payment['description'] }}</td><td class="right">{{ $currency }} {{ $payment['amount'] }}</td></tr>
            @endforeach
        </table>
    @endif

    <table>
        <tr><td>Document amount</td><td class="right">{{ $currency }} {{ $amount }}</td></tr>
        @if($credited !== '0.00')
            <tr><td>Credit notes</td><td class="right">{{ $currency }} {{ $credited }}</td></tr>
        @endif
        @if($balance !== '0.00')
            <tr><td><strong>Balance due</strong></td><td class="right"><strong>{{ $currency }} {{ $balance }}</strong></td></tr>
        @endif
    </table>
</body>
</html>
