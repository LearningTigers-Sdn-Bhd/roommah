<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Night audit') }} {{ $date->format('j M Y') }} - {{ $propertyName }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111827; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 16px 0 4px; }
        .muted { color: #4b5563; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #d1d5db; padding: 3px 4px; vertical-align: top; text-align: left; }
        tr { page-break-inside: avoid; }
        .right { text-align: right; }
        tfoot td { font-weight: bold; border-top: 1px solid #6b7280; }
    </style>
</head>
<body>
    <h1>{{ $propertyName }} - {{ __('Night audit') }} {{ $date->format('j M Y') }}</h1>
    <div class="muted">
        {{ __('Closed by') }} {{ $audit->runBy?->name ?? __('the schedule') }} · {{ $completedAt }} · {{ $currency }}
        @if ($audit->forced)
            <br>{{ __('Forced: :reason', ['reason' => $audit->force_reason]) }}
        @endif
    </div>

    <h2>{{ __('Statistics') }}</h2>
    @if ($stats === null)
        <div class="muted">{{ __('No statistics were saved for this date.') }}</div>
    @else
        <table>
            @foreach ([
                __('Rooms available') => $stats->rooms_available, __('Rooms sold') => $stats->rooms_sold,
                __('Beds available') => $stats->beds_available, __('Beds sold') => $stats->beds_sold,
                __('Occupancy %') => $stats->occupancy, __('ADR') => $stats->adr, __('RevPAR') => $stats->revpar,
                __('Room revenue') => $stats->room_revenue, __('Arrivals') => $stats->arrivals,
                __('Departures') => $stats->departures, __('No-shows') => $stats->no_shows,
                __('In-house guests') => $stats->in_house_guests,
            ] as $label => $value)
                <tr><td>{{ $label }}</td><td class="right">{{ $value }}</td></tr>
            @endforeach
        </table>
    @endif

    <h2>{{ __('Revenue by code') }}</h2>
    @if ($revenue->isEmpty())
        <div class="muted">{{ __('No revenue was posted on this date.') }}</div>
    @else
        <table>
            <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Description') }}</th><th class="right">{{ __('Lines') }}</th><th class="right">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($revenue as $row)
                    <tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td class="right">{{ $row->line_count }}</td><td class="right">{{ $row->amount }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><td colspan="3">{{ __('Total') }}</td><td class="right">{{ $revenueTotal }}</td></tr></tfoot>
        </table>
    @endif

    <h2>{{ __('Payments by method') }}</h2>
    @if ($payments->isEmpty())
        <div class="muted">{{ __('No payments were received on this date.') }}</div>
    @else
        <table>
            <thead><tr><th>{{ __('Method') }}</th><th class="right">{{ __('Count') }}</th><th class="right">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($payments as $row)
                    <tr><td>{{ $row->method ?? __('Refunds') }}</td><td class="right">{{ $row->entries }}</td><td class="right">{{ $row->total }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><td colspan="2">{{ __('Total') }}</td><td class="right">{{ $paymentTotal }}</td></tr></tfoot>
        </table>
    @endif

    @if ($meals !== [])
        <h2>{{ __('Meals for :date (as at printing)', ['date' => $date->addDay()->format('j M Y')]) }}</h2>
        <table>
            <thead><tr><th>{{ __('Meal') }}</th><th class="right">{{ __('Adults') }}</th><th class="right">{{ __('Children') }}</th><th class="right">{{ __('Total') }}</th></tr></thead>
            <tbody>
                @foreach ($meals as $meal)
                    <tr><td>{{ $meal->mealPeriodName }}</td><td class="right">{{ $meal->adults }}</td><td class="right">{{ $meal->children }}</td><td class="right">{{ $meal->guests }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('Exceptions') }}</h2>
    @if ($audit->exceptions->isEmpty())
        <div class="muted">{{ __('This audit had no exceptions.') }}</div>
    @else
        <table>
            <thead><tr><th>{{ __('Type') }}</th><th>{{ __('Reservation') }}</th><th>{{ __('Message') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
                @foreach ($audit->exceptions as $exception)
                    <tr>
                        <td>{{ ucfirst(str_replace('_', ' ', $exception->type->value)) }}</td>
                        <td>{{ $exception->unit?->reservation->reference ?? '—' }}</td>
                        <td>{{ $advice->message(\App\Actions\NightAudit\RecordAuditException::safeCode($exception->message)) }}</td>
                        <td>{{ $exception->resolved_at === null ? __('Open') : __('Resolved') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('Audit steps') }}</h2>
    <table>
        <thead><tr><th>{{ __('Step') }}</th><th>{{ __('Status') }}</th><th class="right">{{ __('Processed') }}</th><th class="right">{{ __('Failed') }}</th></tr></thead>
        <tbody>
            @foreach ($audit->steps as $step)
                <tr>
                    <td>{{ ucfirst(str_replace('_', ' ', $step->step->value)) }}</td>
                    <td>{{ ucfirst($step->status->value) }}</td>
                    <td class="right">{{ $step->processed_count }}</td>
                    <td class="right">{{ $step->failed_count }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
