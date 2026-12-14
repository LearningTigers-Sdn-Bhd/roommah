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
        td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; }
        .right { text-align: right; }
        .footer { margin-top: 20px; border-top: 1px solid #e5e7eb; padding-top: 8px; color: #4b5563; font-size: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $propertyName }} — {{ $title }}</div>
        <div class="meta">Receipt No.: {{ $receiptNumber }} · Received {{ $receivedOn }}</div>
    </div>

    <p><strong>Received from:</strong> {{ $company['name'] }} · Received against the city ledger</p>
    <p>
        <strong>Method:</strong> {{ $method }}
        @if($reference) · <strong>Reference:</strong> {{ $reference }}@endif
    </p>

    <table>
        <tr><td><strong>Amount received</strong></td><td class="right"><strong>{{ $currency }} {{ $amount }}</strong></td></tr>
    </table>

    <p class="meta">Received by: {{ $receivedBy }}@if($notes) · Notes: {{ $notes }}@endif</p>
    @if($footerText)
        <div class="footer">{{ $footerText }}</div>
    @endif
</body>
</html>
