<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; line-height: 1.45; }
        .header { border-bottom: 1px solid #d1d5db; padding-bottom: 8px; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 16px; }
        .meta { color: #6b7280; font-size: 10px; margin-top: 2px; }
        table.fields { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.fields td { padding: 5px 8px; border: 1px solid #e5e7eb; vertical-align: top; }
        table.fields td.label { width: 32%; font-weight: bold; background: #f9fafb; }
        .terms { margin-top: 10px; margin-bottom: 14px; }
        .checklist { list-style: none; padding-left: 0; margin: 8px 0 14px; }
        .checklist li { margin-bottom: 4px; }
        .signature-box { margin-top: 16px; border-top: 1px solid #d1d5db; padding-top: 10px; }
        .signature-img { max-height: 80px; max-width: 240px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $propertyName }}</h1>
        <div class="meta">
            Registration Card
            @if(! empty($number))
                · {{ $number }}
            @endif
        </div>
    </div>

    <table class="fields">
        @foreach($fields as $row)
            <tr>
                <td class="label">{{ $row['label'] ?? '' }}</td>
                <td>{{ $row['value'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>

    <div class="terms">
        {!! $terms['html'] ?? '' !!}
    </div>

    @if(! empty($terms['items']))
        <ul class="checklist">
            @foreach($terms['items'] as $item)
                <li>
                    @if(! $isBlank && ! empty($item['ticked_at']))
                        [x]
                    @else
                        [ ]
                    @endif
                    {{ $item['text'] ?? '' }}
                </li>
            @endforeach
        </ul>
    @endif

    <div class="signature-box">
        @if(! $isBlank && ! empty($signatureDataUri))
            <div><img class="signature-img" src="{{ $signatureDataUri }}" alt="Guest signature"></div>
            <div><strong>Signer:</strong> {{ $signerName }}</div>
            <div class="meta">Signed at: {{ $signedAt }}</div>
        @else
            <div style="height: 60px; border-bottom: 1px solid #9ca3af; width: 260px;"></div>
            <div class="meta">Guest signature &amp; date</div>
        @endif
    </div>
</body>
</html>
