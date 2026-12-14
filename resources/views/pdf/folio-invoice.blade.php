<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoiceNumber }}</title>
    <style>
        body { font-family: {{ $style['fontFamily'] }}; font-size: {{ $style['fontSize'] }}; color: #111827; line-height: 1.45; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 10px; margin-bottom: 14px; }
        .title { font-size: 18px; font-weight: bold; }
        .meta { color: #4b5563; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 6px 4px; text-align: left; @if($style['tableStyle'] !== 'minimal') border-bottom: 1px solid #e5e7eb; @endif }
        @if($style['tableStyle'] === 'shaded')
            thead tr { background-color: #f3f4f6; }
        @endif
        .right { text-align: right; }
        .footer { margin-top: 20px; border-top: 1px solid #e5e7eb; padding-top: 8px; color: #4b5563; font-size: 10px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">{{ $property['name'] }} — Invoice</div>
        @if($property['address'])<div class="meta">{{ $property['address'] }}</div>@endif
        @if($property['contact'])<div class="meta">{{ $property['contact'] }}</div>@endif
        @if($property['registration_number'])<div class="meta">Reg. No.: {{ $property['registration_number'] }}</div>@endif
        @if($property['tin'])<div class="meta">TIN: {{ $property['tin'] }}</div>@endif
        @foreach($property['tax_numbers'] as $taxNumber)
            <div class="meta">{{ $taxNumber['name'] }}: {{ $taxNumber['registration_number'] }}</div>
        @endforeach
    </div>

    <p>
        <strong>Invoice No.:</strong> {{ $invoiceNumber }} ·
        <strong>Date:</strong> {{ $closedAt }} ·
        <strong>Folio:</strong> {{ $folioNumber }} ·
        <strong>{{ $referenceLabel ?? 'Reservation' }}:</strong> {{ $reservationReference }}
    </p>
    <p><strong>Bill to:</strong> {{ $billTo }}@if($externalReference) · <strong>Your ref:</strong> {{ $externalReference }}@endif</p>

    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Description</th>
                <th class="right">Amount ({{ $currency }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach($charges as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td class="right">{{ $row['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($taxBreakdown !== [])
        <table>
            @foreach($taxBreakdown as $tax)
                <tr>
                    <td>{{ $tax['name'] }}</td>
                    <td class="right">{{ $currency }} {{ $tax['amount'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <table>
        <tr><td><strong>Total charges</strong></td><td class="right"><strong>{{ $currency }} {{ $chargesTotal }}</strong></td></tr>
        <tr><td><strong>Paid</strong></td><td class="right">{{ $currency }} {{ $paid }}</td></tr>
        @if($billed !== '0.00')
            <tr><td><strong>Billed</strong></td><td class="right">{{ $currency }} {{ $billed }}</td></tr>
        @endif
        <tr><td><strong>Balance</strong></td><td class="right"><strong>{{ $currency }} {{ $balance }}</strong></td></tr>
    </table>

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

    @if($bankDetails)
        <p class="meta"><strong>Payment notes:</strong> {{ $bankDetails }}</p>
    @endif
    @if($showSignatureLines)
        <p class="meta">Guest signature: __________________________ &nbsp;&nbsp; Staff signature: __________________________</p>
    @endif
    @if($footerText)
        <div class="footer">{{ $footerText }}</div>
    @endif
</body>
</html>
