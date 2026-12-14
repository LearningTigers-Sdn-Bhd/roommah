<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $receiptNumber }}</title>
    <style>
        body { font-family: {{ $style['fontFamily'] }}; font-size: {{ $style['fontSize'] }}; color: #111827; line-height: 1.45; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 18px; font-weight: bold; }
        .meta { color: #4b5563; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; text-align: left; }
        .right { text-align: right; }
        .footer { margin-top: 20px; border-top: 1px solid #e5e7eb; padding-top: 8px; color: #4b5563; font-size: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $propertyName }} — Payment Receipt</div>
        <div class="meta">Receipt No.: {{ $receiptNumber }} · Posted {{ $postingDate }} · Received {{ $receivedAt }}</div>
    </div>

    <p>
        <strong>Received from:</strong> {{ $payerName }} ·
        <strong>{{ $referenceLabel ?? 'Reservation' }}:</strong> {{ $reservationReference }} ·
        <strong>Folio:</strong> {{ $folioNumber }}
    </p>
    <p>
        <strong>Method:</strong> {{ $method }}
        @if($reference) · <strong>Reference:</strong> {{ $reference }}@endif
        · <strong>Purpose:</strong> {{ $purpose }}
        @if($receivedOn) · <strong>Received on:</strong> {{ $receivedOn }}@endif
    </p>

    <table>
        <tr><td>Amount applied to bill</td><td class="right">{{ $currency }} {{ $amountPaid }}</td></tr>
        @if($surcharge !== null)
            <tr><td>Surcharge</td><td class="right">{{ $currency }} {{ $surcharge }}</td></tr>
        @endif
        @if($surchargeTax !== null && $surchargeTax !== '0.00')
            <tr><td>Surcharge tax</td><td class="right">{{ $currency }} {{ $surchargeTax }}</td></tr>
        @endif
        <tr><td><strong>Total received</strong></td><td class="right"><strong>{{ $currency }} {{ $total }}</strong></td></tr>
    </table>

    <p class="meta">Received by: {{ $receivedBy }}@if($notes) · Notes: {{ $notes }}@endif</p>
    @if($footerText)
        <div class="footer">{{ $footerText }}</div>
    @endif
</body>
</html>
