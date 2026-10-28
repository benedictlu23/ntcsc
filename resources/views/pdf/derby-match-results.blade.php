<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Official Match Results Log - {{ $derby['title'] ?? 'Derby' }}</title>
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

        /* Summary card */
        .summary-card {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px 10px;
            margin-bottom: 10px;
            display: table;
            width: 100%;
            font-size: 8.5px;
            color: #334155;
        }

        .summary-col {
            display: table-cell;
            vertical-align: middle;
        }

        /* Results Table */
        table.results-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        table.results-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 5px 5px;
            border: 1px solid #0f172a;
            text-align: left;
        }

        table.results-table th.center {
            text-align: center;
        }

        table.results-table td {
            padding: 4.5px 5px;
            font-size: 8.5px;
            border: 1px solid #e2e8f0;
            vertical-align: middle;
        }

        table.results-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }

        .fight-number {
            font-size: 9.5px;
            font-weight: 800;
            color: #0f172a;
            text-align: center;
        }

        .meron-text {
            color: #b91c1c;
            font-weight: 700;
        }

        .wala-text {
            color: #1d4ed8;
            font-weight: 700;
        }

        .winner-badge {
            display: inline-block;
            font-weight: 800;
            font-size: 8px;
            padding: 2px 5px;
            border-radius: 3px;
            text-transform: uppercase;
            text-align: center;
        }

        .win-meron {
            background-color: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fca5a5;
        }

        .win-wala {
            background-color: #dbeafe;
            color: #1d4ed8;
            border: 1px solid #93c5fd;
        }

        .win-draw {
            background-color: #fef3c7;
            color: #92400e;
            border: 1px solid #fcd34d;
        }

        .win-other {
            background-color: #f1f5f9;
            color: #64748b;
            border: 1px solid #cbd5e1;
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

    {{-- Header --}}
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
                    <strong>STATUS:</strong> {{ $derby['is_locked'] ? 'OFFICIALLY FINALIZED & LOCKED' : 'CERTIFIED LOG' }}
                </div>
            </div>
            <div class="header-right">
                <div class="report-badge">Official Match Results Log</div>
                <div class="gen-date">Generated: {{ $generated_at }}</div>
            </div>
        </div>
    </div>

    {{-- Summary Bar --}}
    <div class="summary-card">
        <div class="summary-col" style="width: 50%;">
            <strong>TOURNAMENT BOUTS:</strong>
            Total Matches: <strong>{{ $total_fights }}</strong> &bull;
            Confirmed Results: <strong>{{ $confirmed_fights }}</strong>
        </div>
        <div class="summary-col" style="width: 50%; text-align: right;">
            <strong>OFFICIAL AUDIT:</strong> All results certified by ring referees and match officials.
        </div>
    </div>

    {{-- Results Table --}}
    <table class="results-table">
        <thead>
            <tr>
                <th style="width: 6%;" class="center">Fight</th>
                <th style="width: 30%;">Left / Meron Competitor</th>
                <th style="width: 30%;">Right / Wala Competitor</th>
                <th style="width: 14%;" class="center">Official Result</th>
                <th style="width: 10%;" class="center">Duration</th>
                <th style="width: 10%;" class="center">Certified By</th>
            </tr>
        </thead>
        <tbody>
            @forelse($fights as $fight)
                <tr>
                    <td class="fight-number">
                        #{{ $fight['fight_number'] }}
                    </td>
                    <td>
                        <div class="meron-text">{{ $fight['left']['entry_name'] }}</div>
                        <div style="font-size: 7.5px; color: #64748b;">
                            {{ $fight['left']['owner'] }} &bull; Band #{{ $fight['left']['wing_band'] }} ({{ $fight['left']['weight'] }}g)
                        </div>
                    </td>
                    <td>
                        <div class="wala-text">{{ $fight['right']['entry_name'] }}</div>
                        <div style="font-size: 7.5px; color: #64748b;">
                            {{ $fight['right']['owner'] }} &bull; Band #{{ $fight['right']['wing_band'] }} ({{ $fight['right']['weight'] }}g)
                        </div>
                    </td>
                    <td class="center">
                        @if($fight['winning_position'] === 'LEFT')
                            <span class="winner-badge win-meron">MERON WIN</span>
                        @elseif($fight['winning_position'] === 'RIGHT')
                            <span class="winner-badge win-wala">WALA WIN</span>
                        @elseif($fight['winning_position'] === 'DRAW')
                            <span class="winner-badge win-draw">DRAW (TABLA)</span>
                        @elseif($fight['winning_position'] === 'CANCELLED')
                            <span class="winner-badge win-other">CANCELLED</span>
                        @elseif($fight['winning_position'] === 'NO_CONTEST')
                            <span class="winner-badge win-other">NO CONTEST</span>
                        @elseif($fight['winning_position'] === 'CARRY_OVER')
                            <span class="winner-badge win-other" style="background-color: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;">CARRY OVER</span>
                        @else
                            <span class="winner-badge win-other">PENDING</span>
                        @endif
                    </td>
                    <td class="center" style="font-family: monospace; font-size: 8px;">
                        {{ $fight['duration'] }}
                    </td>
                    <td class="center" style="font-size: 8px; color: #475569;">
                        {{ $fight['confirmed_by'] }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="center" style="padding: 15px; color: #64748b;">
                        No scheduled bouts found for this event.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Official Certification & Signatures Section --}}
    <div class="signatures-container">
        <div class="signatures-title">Certification of Official Bouts and Fight Durations</div>
        <div class="signatures-table">
            <div class="signature-col">
                <div class="signature-line">
                    <div class="signer-name">Ringside Referee</div>
                    <div class="signer-title">Official Pit Judge (Sentensyador)</div>
                </div>
            </div>
            <div class="signature-col">
                <div class="signature-line">
                    <div class="signer-name">Chief Tabulator</div>
                    <div class="signer-title">Audit & Scoring Committee</div>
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
            NTCSC Derby Arena System &bull; Official Chronological Fight Log
        </div>
        <div class="footer-right">
            Page 1 of 1 &bull; Certified Authenticated Record
        </div>
    </div>

</body>
</html>
