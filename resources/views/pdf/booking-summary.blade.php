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
            <tr><td><strong>Posted charges</strong></td><td class="right">{{ $currency }} {{ $money['charged'] }}</td></tr>
            <tr><td><strong>Scheduled charges</strong></td><td class="right">{{ $currency }} {{ $money['scheduled_total'] }}</td></tr>
            <tr><td><strong>Projected total</strong></td><td class="right"><strong>{{ $currency }} {{ $money['projected_total'] }}</strong></td></tr>
            <tr><td><strong>Paid</strong></td><td class="right">{{ $currency }} {{ $money['paid'] }}</td></tr>
            @if($money['billed'] !== '0.00')
                <tr><td><strong>Billed</strong></td><td class="right">{{ $currency }} {{ $money['billed'] }}</td></tr>
            @endif
            <tr><td><strong>Posted balance</strong></td><td class="right">{{ $currency }} {{ $money['balance'] }}</td></tr>
            <tr><td><strong>{{ $projectedBalanceIsCredit ? 'Projected credit' : 'Projected balance' }}</strong></td><td class="right"><strong>{{ $currency }} {{ $money['projected_balance'] }}</strong></td></tr>
        </table>
        @if($money['projection_incomplete'])
            <p class="meta">Projected totals are incomplete because required pricing or tax data is missing.</p>
        @else
            <p class="meta">The posted balance reflects ledger entries recorded so far. Scheduled charges may still be due; projected totals include scheduled charges and taxes.</p>
        @endif
        @if($payments !== [])
            <p><strong>Payments</strong></p>
            <table>
                @foreach($payments as $payment)
                    <tr>
                        <td>{{ $payment['date'] }}</td>
                        <td>{{ $payment['receipt_number'] ?? '' }}</td>
                        <td>{{ $payment['description'] }}</td>
                        <td class="right">{{ $currency }} {{ $payment['amount'] }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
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
