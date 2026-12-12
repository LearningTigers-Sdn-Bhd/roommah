<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $reference }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111827; line-height: 1.5; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 10px; margin-bottom: 16px; }
        .title { font-size: 18px; font-weight: bold; }
        .meta { color: #4b5563; font-size: 11px; }
        .section { margin-top: 14px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; text-align: left; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $propertyName }} — {{ $title }}</div>
        <div class="meta">Reference: {{ $reference }} · Issued: {{ $issuedDate }}</div>
    </div>

    @if($showRecipient)
        <p><strong>{{ $recipientName }}</strong></p>
    @endif

    <div class="section">{!! $bodyHtml !!}</div>

    <div class="section">
        <strong>Your booking</strong>
        <table>
            <tr><td>Arrival</td><td>{{ $staySummary['first_arrival'] }}</td></tr>
            <tr><td>Departure</td><td>{{ $staySummary['last_departure'] }}</td></tr>
            <tr><td>Nights</td><td>{{ $staySummary['room_nights'] }}</td></tr>
            @if($showPrices)
                <tr><td>Room total</td><td>{{ $currency }} {{ $money['room_total'] }}</td></tr>
                <tr><td>Paid</td><td>{{ $currency }} {{ $money['paid'] }}</td></tr>
                <tr><td>Posted balance</td><td>{{ $currency }} {{ $money['balance'] }}</td></tr>
            @endif
        </table>
    </div>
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
