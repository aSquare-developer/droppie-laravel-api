<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Trip Log</title>

    <style>
        @page {
            size: A4 landscape;
            margin: 24px 24px 36px;

            @bottom-right {
                content: "Page " counter(page) " of " counter(pages);
                color: #666;
                font-size: 8px;
            }
        }

        body {
            font-family: Inter, sans-serif;
            font-size: 9px;
            color: #222;
        }

        h1 {
            text-align: center;
            margin: 0 0 4px;
            font-size: 20px;
        }

        .subtitle {
            text-align: center;
            margin-bottom: 16px;
            color: #555;
        }

        .summary {
            width: 100%;
            margin-bottom: 16px;
            border: 1px solid #999;
            border-collapse: collapse;
        }

        .summary td {
            width: 25%;
            padding: 6px;
            border: 0;
        }

        .summary-label {
            display: block;
            margin-bottom: 2px;
            color: #666;
            font-size: 8px;
            text-transform: uppercase;
        }

        .routes {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .routes th,
        .routes td {
            border: 1px solid #999;
            padding: 5px;
            vertical-align: top;
            overflow-wrap: break-word;
        }

        .routes tr {
            break-inside: avoid;
        }

        .routes th {
            background: #eee;
            font-size: 8px;
            text-align: left;
        }

        .date {
            width: 12%;
        }

        .address {
            width: 42%;
        }

        .reading {
            width: 14%;
            text-align: right;
        }

        .mode {
            color: #555;
            font-size: 0.9em;
        }

        .distance {
            width: 14%;
            text-align: right;
        }

        /* Google Maps attribution: 18px logo with at least 10px clear space on the sides and top, 5px below. */
        .google-attribution {
            float: left;
            padding: 10px 10px 5px;
        }

        .google-attribution img {
            display: block;
            width: auto;
            height: 18px;
        }

        .total {
            margin-top: 12px;
            font-size: 11px;
            font-weight: bold;
            text-align: right;
        }
    </style>
</head>
<body>
    @php
        $carKm = collect($report->rows)->filter(fn ($row) => ($row['travel_mode'] ?? 'drive') === 'drive')->sum('distance_km');
        $otherModeKm = collect($report->rows)->sum('distance_km') - $carKm;
    @endphp
    <h1>Trip Log</h1>

    <div class="subtitle">
        Period: {{ $from }} &ndash; {{ $to }}
    </div>

    <table class="summary">
        <tr>
            <td>
                <span class="summary-label">Driver</span>
                <strong>{{ $report->profile_snapshot['first_name'] }} {{ $report->profile_snapshot['last_name'] }}</strong><br>
                {{ $report->profile_snapshot['email'] }}@if ($report->profile_snapshot['country']) &middot; {{ $report->profile_snapshot['country'] }}@endif
            </td>
            <td>
                <span class="summary-label">Company</span>
                {{ $report->profile_snapshot['company_name'] ?: 'Not specified' }}
            </td>
            <td>
                <span class="summary-label">Vehicle</span>
                <strong>{{ $report->vehicle_snapshot['registration_number'] ?: 'Not specified' }}</strong><br>
                {{ $report->vehicle_snapshot['make_model'] ?: 'Make and model not specified' }}
            </td>
            <td>
                <span class="summary-label">Summary</span>
                {{ count($report->rows) }} trips<br>
                {{ number_format($report->total_distance_km, 1, '.', ' ') }} km
                @if ($otherModeKm > 0 && $carKm > 0)
                    <br>by car {{ number_format($carKm, 1, '.', ' ') }} km
                @endif
            </td>
        </tr>
    </table>

    <table class="routes">
        <thead>
            <tr>
                <th class="date">Date</th>
                <th class="address">Departure and destination (business trip purpose)</th>
                <th class="reading">Odometer start, km</th>
                <th class="reading">Odometer end, km</th>
                <th class="distance">Route distance, km</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report->rows as $row)
                <tr>
                    <td class="date">{{ \Carbon\Carbon::parse($row['date'])->format('d.m.Y') }}</td>
                    <td class="address">
                        {{ $row['start_address'] }}<br>
                        &rarr; {{ $row['end_address'] }}
                        @if (($row['travel_mode'] ?? 'drive') !== 'drive')
                            <br><span class="mode">{{ \App\Enums\TravelMode::tryFrom($row['travel_mode'])?->label() }}</span>
                        @endif
                    </td>
                    {{-- Only car trips have odometer readings. --}}
                    <td class="reading">{{ isset($row['odometer_start_km']) ? number_format($row['odometer_start_km'], 1, '.', ' ') : '–' }}</td>
                    <td class="reading">{{ isset($row['odometer_end_km']) ? number_format($row['odometer_end_km'], 1, '.', ' ') : '–' }}</td>
                    <td class="distance">{{ number_format($row['distance_km'], 1, '.', ' ') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">No completed routes found for this period.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Addresses and distances come from Google, so the logo sits right below the table. The official
         file is embedded unchanged as a data URL, so the PDF engine needs no file access. --}}
    <div class="google-attribution">
        <img src="data:image/svg+xml;base64,{{ base64_encode(file_get_contents(public_path('images/google-maps/GoogleMaps_Logo_Gray.svg'))) }}" alt="Google Maps">
    </div>

    <div class="total">
        Total: {{ number_format($report->total_distance_km, 1, '.', ' ') }} km
    </div>
</body>
</html>
