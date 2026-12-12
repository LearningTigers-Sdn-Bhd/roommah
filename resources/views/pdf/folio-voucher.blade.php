<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Folio voucher</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px; text-align: left; border-bottom: 1px solid #ddd; }
        .amount { text-align: right; }
        .copy { page-break-after: always; }
    </style>
</head>
<body>
    @foreach (['Guest copy', 'Hotel copy'] as $copy)
        <section @class(['copy' => ! $loop->last])>
            <h1>{{ $propertyName }}</h1>
            <p>Folio voucher · {{ $copy }}</p>
            <p>{{ $reference }}@if($folioNumber) · {{ $folioNumber }}@endif</p>
            <table>
                <thead><tr><th>Service date</th><th>Description</th><th class="amount">Amount ({{ $currency }})</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row->date }}@if($row->postedDate)<br>Posted {{ $row->postedDate }}@endif</td>
                            <td>{{ $row->description }}</td>
                            <td class="amount">{{ $row->amount }}</td>
                        </tr>
                    @endforeach
                    <tr><th colspan="2">Total</th><th class="amount">{{ $total }}</th></tr>
                </tbody>
            </table>
            @if ($print->show_signature_lines)
                <p>Signature ___________________________________</p>
            @endif
            @if ($print->footer_text)
                <p>{{ $print->footer_text }}</p>
            @endif
        </section>
    @endforeach
</body>
</html>
