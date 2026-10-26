<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Official Championship Standings - {{ $derby['title'] ?? 'Derby' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm 12mm 12mm;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #0f172a;
            font-size: 10px;
            line-height: 1.35;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
        }

        .header-container {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .header-top {
            display: table;
            width: 100%;
        }

        .header-left {
            display: table-cell;
            vertical-align: middle;
            width: 65%;
        }

        .header-right {
            display: table-cell;
            vertical-align: middle;
            text-align: right;
            width: 35%;
        }

        .arena-name {
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #0f172a;
            text-transform: uppercase;
            margin: 0 0 2px 0;
        }

        .derby-title {
            font-size: 12px;
            font-weight: 700;
            color: #b45309;
            text-transform: uppercase;
            margin: 0 0 2px 0;
        }

        .derby-meta {
            font-size: 9px;
            color: #475569;
            margin: 0;
        }

        .report-badge {
            display: inline-block;
            background-color: #0f172a;
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 700;
            padding: 4px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .gen-date {
            font-size: 8px;
            color: #64748b;
            margin: 0;
        }

        /* Rules summary pill box */
        .rules-card {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px 10px;
            margin-bottom: 10px;
            display: table;
            width: 100%;
        }

        .rules-col {
            display: table-cell;
            vertical-align: middle;
            font-size: 8.5px;
            color: #334155;
        }

        .rules-col strong {
            color: #0f172a;
        }

        /* Champion Banner */
        .champion-box {
            background-color: #fef3c7;
            border: 1.5px solid #f59e0b;
            border-radius: 4px;
            padding: 8px 12px;
            margin-bottom: 12px;
            display: table;
            width: 100%;
        }

        .champion-title {
            font-size: 11px;
            font-weight: 800;
            color: #92400e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .champion-names {
            font-size: 10px;
            font-weight: 700;
            color: #0f172a;
            margin-top: 2px;
        }

        /* Standings Table */
        table.standings-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        table.standings-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 5px 6px;
            border: 1px solid #0f172a;
            text-align: left;
        }

        table.standings-table th.center {
            text-align: center;
        }

        table.standings-table th.right {
            text-align: right;
        }

        table.standings-table td {
            padding: 5px 6px;
            font-size: 9px;
            border: 1px solid #e2e8f0;
            vertical-align: middle;
        }

        table.standings-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }

        table.standings-table tr.champion-row td {
            background-color: #fffbeb !important;
            font-weight: 600;
        }

        .rank-badge {
            display: inline-block;
            font-weight: 800;
            font-size: 8.5px;
            padding: 2px 5px;
            border-radius: 3px;
            text-align: center;
        }

        .rank-1 {
            background-color: #f59e0b;
            color: #0f172a;
        }

        .rank-2 {
            background-color: #94a3b8;
            color: #0f172a;
        }

        .rank-3 {
            background-color: #d97706;
            color: #ffffff;
        }

        .rank-other {
            background-color: #e2e8f0;
            color: #475569;
        }

        .points-cell {
            font-weight: 800;
            font-size: 10.5px;
            color: #b45309;
            text-align: right;
            font-family: monospace;
        }

        .record-cell {
            text-align: center;
            font-family: monospace;
            font-size: 8.5px;
        }

        /* Signatures Section */
        .signatures-container {
            margin-top: 25px;
            page-break-inside: avoid;
        }

        .signatures-title {
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            color: #475569;
            margin-bottom: 20px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 3px;
        }

        .signatures-table {
            display: table;
            width: 100%;
        }

        .signature-col {
            display: table-cell;
            width: 33.33%;
            text-align: center;
            vertical-align: bottom;
            padding: 0 10px;
        }

        .signature-line {
            border-top: 1px solid #0f172a;
            margin-top: 35px;
            padding-top: 4px;
        }

        .signer-name {
            font-size: 9px;
            font-weight: 700;
            color: #0f172a;
            text-transform: uppercase;
        }

        .signer-title {
            font-size: 7.5px;
            color: #64748b;
            text-transform: uppercase;
        }

        /* Footer */
        .footer {
            margin-top: 15px;
            border-top: 1px solid #cbd5e1;
            padding-top: 4px;
            font-size: 7.5px;
            color: #64748b;
            display: table;
            width: 100%;
        }

        .footer-left {
            display: table-cell;
            text-align: left;
        }

        .footer-right {
            display: table-cell;
            text-align: right;
        }
    </style>
</head>
<body>

    {{-- Official Header --}}
    <div class="header-container">
        <div class="header-top">
            <div class="header-left">
                <div class="arena-name">NTCSC Arena Tournament System</div>
                <div class="derby-title">{{ $derby['title'] }}</div>
                <div class="derby-meta">
                    <strong>REF NO:</strong> {{ $derby['reference'] }} &bull;
                    <strong>DATE:</strong> {{ $derby['schedule'] }} &bull;
                    @if(!empty($derby['description']))
                        <strong>VENUE:</strong> {{ $derby['description'] }} &bull;
                    @endif
                    <strong>STATUS:</strong> {{ $derby['is_locked'] ? 'OFFICIALLY FINALIZED & LOCKED' : 'CERTIFIED STANDINGS' }}
                </div>
            </div>
            <div class="header-right">
                <div class="report-badge">Official Standings Report</div>
                <div class="gen-date">Generated: {{ $generated_at }}</div>
            </div>
        </div>
    </div>

    {{-- Rules & Scoring Metrics Bar --}}
    <div class="rules-card">
        <div class="rules-col" style="width: 40%;">
            <strong>SCORING RULES:</strong>
            Win: <strong>{{ number_format($rules['win_points'], 1) }}</strong> |
            Draw (Tabla): <strong>{{ number_format($rules['draw_points'], 1) }}</strong> |
            Loss: <strong>{{ number_format($rules['loss_points'], 1) }}</strong>
        </div>
        <div class="rules-col" style="width: 35%;">
            <strong>TIE-BREAKER:</strong>
            {{ $rules['tie_breaker_rule'] === 'CO_CHAMPIONS' ? 'Co-Championship (Shared Rank & Prize)' : 'Fastest Kill Time (Cumulative)' }}
        </div>
        <div class="rules-col" style="width: 25%; text-align: right;">
            <strong>ENTRIES:</strong> {{ $total_entries }} &bull;
            <strong>FIGHTS:</strong> {{ $confirmed_fights }}/{{ $total_fights }}
        </div>
    </div>

    {{-- Champion Spotlight (if certified) --}}
    @if(!empty($champions))
        <div class="champion-box">
            <div class="champion-title">
                🏆 TOURNAMENT {{ count($champions) > 1 ? 'CO-CHAMPIONS' : 'SOLO CHAMPION' }}
            </div>
            <div class="champion-names">
                @foreach($champions as $champ)
                    <span>
                        <strong>{{ $champ['entry_name'] }}</strong> ({{ $champ['owner'] }}) —
                        <span style="color: #b45309;">{{ number_format($champ['points'], 1) }} pts</span>
                        [{{ $champ['wins'] }}W - {{ $champ['losses'] }}L - {{ $champ['draws'] }}D]
                    </span>
                    @if(! $loop->last) &bull; @endif
                @endforeach
            </div>
        </div>
    @endif

    {{-- Standings Table --}}
    <table class="standings-table">
        <thead>
            <tr>
                <th style="width: 7%;" class="center">Rank</th>
                <th style="width: 28%;">Entry Name</th>
                <th style="width: 23%;">Owner / Handler</th>
                <th style="width: 7%;" class="center">Cat</th>
                <th style="width: 7%;" class="center">Fights</th>
                <th style="width: 14%;" class="center">W - L - D</th>
                <th style="width: 14%;" class="right">Total Points</th>
            </tr>
        </thead>
        <tbody>
            @forelse($standings as $entry)
                <tr class="{{ $entry['rank'] === 1 ? 'champion-row' : '' }}">
                    <td class="center">
                        <span class="rank-badge {{ $entry['rank'] === 1 ? 'rank-1' : ($entry['rank'] === 2 ? 'rank-2' : ($entry['rank'] === 3 ? 'rank-3' : 'rank-other')) }}">
                            {{ $entry['rank'] === 1 ? '1ST' : ($entry['rank'] === 2 ? '2ND' : ($entry['rank'] === 3 ? '3RD' : '#' . $entry['rank'])) }}
                        </span>
                    </td>
                    <td>
                        <strong>{{ $entry['entry_name'] }}</strong>
                        @if($entry['is_tied'])
                            <span style="font-size: 7.5px; color: #b45309;">(Tied)</span>
                        @endif
                    </td>
                    <td>{{ $entry['owner'] }}</td>
                    <td class="center" style="font-size: 8px;">{{ $entry['category'] ?? '-' }}</td>
                    <td class="center" style="font-family: monospace;">{{ $entry['fights_count'] }}</td>
                    <td class="record-cell">
                        <strong style="color: #15803d;">{{ $entry['wins'] }}</strong> -
                        <strong style="color: #b91c1c;">{{ $entry['losses'] }}</strong> -
                        <strong style="color: #1d4ed8;">{{ $entry['draws'] }}</strong>
                    </td>
                    <td class="points-cell">
                        {{ number_format($entry['points'], 1) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="center" style="padding: 15px; color: #64748b;">
                        No official entries recorded for this event.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Official Certification & Signatures Section --}}
    <div class="signatures-container">
        <div class="signatures-title">Certification of Official Standings & Results</div>
        <div class="signatures-table">
            <div class="signature-col">
                <div class="signature-line">
                    <div class="signer-name">Chief Scorer & Tabulator</div>
                    <div class="signer-title">Audit & Certification Committee</div>
                </div>
            </div>
            <div class="signature-col">
                <div class="signature-line">
                    <div class="signer-name">Official Matchmaker</div>
                    <div class="signer-title">Pairing & Fight Operations</div>
                </div>
            </div>
            <div class="signature-col">
                <div class="signature-line">
                    <div class="signer-name">Pit Manager / Operator</div>
                    <div class="signer-title">National Cockers Arena</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Footer --}}
    <div class="footer">
        <div class="footer-left">
            NTCSC Derby Arena System &bull; Confidential & Official Championship Document
        </div>
        <div class="footer-right">
            Page 1 of 1 &bull; Certified Authenticated Record
        </div>
    </div>

</body>
</html>
