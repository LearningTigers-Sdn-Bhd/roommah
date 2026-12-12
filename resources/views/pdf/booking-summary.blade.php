<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $reference }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111827; line-height: 1.45; }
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
        <div class="meta">{{ $reference }} · As at {{ $asAt }} · Not a tax invoice</div>
    </div>

    <p><strong>Bill to:</strong> {{ $billTo }}@if($externalReference) · <strong>Your ref:</strong> {{ $externalReference }}@endif</p>

    <table>
        <thead>
            <tr>
                <th>Room Type</th>
                <th>Stay</th>
                <th>Status</th>
                @if(! $withoutPrices)
                    <th>Rate Plan</th>
                    <th class="right">Total ({{ $currency }})</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($units as $unit)
                <tr>
                    <td>{{ $unit->roomTypeName }}</td>
                    <td>{{ $unit->arrivalDate }} to {{ $unit->departureDate }}</td>
                    <td>{{ $unit->status }}</td>
                    @if(! $withoutPrices)
                        <td>{{ $unit->ratePlanName }}</td>
                        <td class="right">{{ $unit->unitTotal }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    @if(! $withoutPrices)
        <table>
            <tr><td><strong>Room total</strong></td><td class="right">{{ $currency }} {{ $money['room_total'] }}</td></tr>
            <tr><td><strong>Charged</strong></td><td class="right">{{ $currency }} {{ $money['charged'] }}</td></tr>
            <tr><td><strong>Paid</strong></td><td class="right">{{ $currency }} {{ $money['paid'] }}</td></tr>
            <tr><td><strong>Billed</strong></td><td class="right">{{ $currency }} {{ $money['billed'] }}</td></tr>
            <tr><td><strong>Posted balance</strong></td><td class="right"><strong>{{ $currency }} {{ $money['balance'] }}</strong></td></tr>
        </table>
        <p class="meta">The posted balance reflects ledger entries recorded so far. Scheduled charges may still be due.</p>
    @endif
    @if($cancellationPolicies !== [])
        <p><strong>Cancellation policy</strong></p>
        @foreach($cancellationPolicies as $line)
            <p>{{ $line }}</p>
        @endforeach
    @endif
    @if($paymentDetails !== [])
        <p><strong>Payment details</strong></p>
        @foreach($paymentDetails as $line)
            <p>{{ $line }}</p>
        @endforeach
    @endif
</body>
</html>
