<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Group Receipts</title>
    <style>
        body { font-family: {{ $receipts[0]['style']['fontFamily'] ?? 'sans-serif' }}; font-size: {{ $receipts[0]['style']['fontSize'] ?? '12px' }}; color: #111827; line-height: 1.45; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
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
@foreach($receipts as $receipt)
    <div class="page">
        <div class="header">
            <div class="title">{{ $receipt['propertyName'] }} — Payment Receipt</div>
            <div class="meta">Receipt No.: {{ $receipt['receiptNumber'] }} · Posted {{ $receipt['postingDate'] }} · Received {{ $receipt['receivedAt'] }}</div>
        </div>
        <p>
            <strong>Received from:</strong> {{ $receipt['payerName'] }} ·
            <strong>Reservation:</strong> {{ $receipt['reservationReference'] }} ·
            <strong>Folio:</strong> {{ $receipt['folioNumber'] }}
        </p>
        <p>
            <strong>Method:</strong> {{ $receipt['method'] }}
            @if($receipt['reference']) · <strong>Reference:</strong> {{ $receipt['reference'] }}@endif
            · <strong>Purpose:</strong> {{ $receipt['purpose'] }}
            @if($receipt['receivedOn']) · <strong>Received on:</strong> {{ $receipt['receivedOn'] }}@endif
        </p>
        <table>
            <tr><td>Amount applied to bill</td><td class="right">{{ $receipt['currency'] }} {{ $receipt['amountPaid'] }}</td></tr>
            @if($receipt['surcharge'] !== null)
                <tr><td>Surcharge</td><td class="right">{{ $receipt['currency'] }} {{ $receipt['surcharge'] }}</td></tr>
            @endif
            @if($receipt['surchargeTax'] !== null && $receipt['surchargeTax'] !== '0.00')
                <tr><td>Surcharge tax</td><td class="right">{{ $receipt['currency'] }} {{ $receipt['surchargeTax'] }}</td></tr>
            @endif
            <tr><td><strong>Total received</strong></td><td class="right"><strong>{{ $receipt['currency'] }} {{ $receipt['total'] }}</strong></td></tr>
        </table>
        <p class="meta">Received by: {{ $receipt['receivedBy'] }}@if($receipt['notes']) · Notes: {{ $receipt['notes'] }}@endif</p>
        @if($receipt['footerText'])
            <div class="footer">{{ $receipt['footerText'] }}</div>
        @endif
    </div>
@endforeach
</body>
</html>
