<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Empty Match Schedule - {{ $derby['title'] ?? 'Derby' }}</title>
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
            color: #1a202c;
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
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #0f172a;
            text-transform: uppercase;
            margin: 0 0 2px 0;
        }

        .derby-title {
            font-size: 13px;
            font-weight: 700;
            color: #1e3a8a;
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
            font-size: 10px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .ref-pill {
            font-family: 'Courier New', Courier, monospace;
            font-size: 10px;
            font-weight: 700;
            color: #334155;
        }

        /* Summary Banner */
        .summary-banner {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 5px solid #2563eb;
            border-radius: 4px;
            padding: 8px 12px;
            margin-bottom: 12px;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }

        .summary-table td {
            padding: 2px 4px;
            vertical-align: top;
        }

        .summary-label {
            font-size: 8.5px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .summary-value-primary {
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
        }

        .summary-value {
            font-size: 10px;
            font-weight: 700;
            color: #1e293b;
        }

        /* Matches Table */
        .table-section-title {
            font-size: 10px;
            font-weight: 700;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0 0 6px 0;
        }

        .matches-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .matches-table thead {
            display: table-header-group;
        }

        .matches-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .matches-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 5px 4px;
            border: 1px solid #0f172a;
            text-align: center;
        }

        .matches-table th.th-left {
            background-color: #1e3a8a;
            border-color: #1e3a8a;
        }

        .matches-table th.th-right {
            background-color: #581c87;
            border-color: #581c87;
        }

        .matches-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 4px;
            font-size: 9.5px;
            vertical-align: middle;
            height: 24px;
        }

        .fight-num {
            font-weight: 800;
            font-size: 10.5px;
            color: #0f172a;
            text-align: center;
            display: block;
        }

        .time-col {
            font-family: 'Courier New', Courier, monospace;
            font-size: 9px;
            color: #475569;
            text-align: center;
            font-weight: 700;
        }

        .blank-cell {
            background-color: #ffffff;
        }

        .footer-note {
            margin-top: 10px;
            border-top: 1px solid #e2e8f0;
            padding-top: 5px;
            font-size: 7.5px;
            color: #94a3b8;
            display: table;
            width: 100%;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .footer-left {
            display: table-cell;
            text-align: left;
        }

        .footer-right {
            display: table-cell;
            text-align: right;
        }

        .no-fights {
            padding: 25px;
            text-align: center;
            color: #64748b;
            font-style: italic;
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            border-radius: 4px;
        }
    </style>
</head>
<body>

    {{-- Header --}}
    <div class="header-container">
        <div class="header-top">
            <div class="header-left">
                <div class="arena-name">NEW TAGUM CITY SPORTS CENTER</div>
                <div class="derby-title">{{ $derby['title'] }}</div>
                <div class="derby-meta">
                    {{ $derby['type'] }} &bull; 
                    Date: <strong>{{ $schedule['date'] }}</strong> &bull; 
                    Start Time: <strong>{{ $schedule['time'] }}</strong>
                    @if(!empty($schedule['game_per_hour']))
                        &bull; Games/Hr: {{ $schedule['game_per_hour'] }}
                    @endif
                    @if(!empty($schedule['min_interval']))
                        &bull; Min Interval: {{ $schedule['min_interval'] }}
                    @endif
                </div>
            </div>
            <div class="header-right">
                <div class="report-badge">Empty Match Schedule</div>
                <div class="ref-pill">Ref: {{ $schedule['reference'] }}</div>
            </div>
        </div>
    </div>

    {{-- Summary Banner --}}
    <div class="summary-banner">
        <table class="summary-table">
            <tr>
                <td style="width: 40%;">
                    <div class="summary-label">Derby Event</div>
                    <div class="summary-value-primary">{{ $derby['title'] }}</div>
                    @if(!empty($derby['description']))
                        <div style="font-size: 8.5px; color: #64748b; margin-top: 1px;">{{ $derby['description'] }}</div>
                    @endif
                </td>
                <td style="width: 20%;">
                    <div class="summary-label">Event Date & Time</div>
                    <div class="summary-value">{{ $schedule['date'] }}</div>
                    <div style="font-size: 8.5px; color: #475569;">{{ $schedule['time'] }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="summary-label">Derby Type / Max</div>
                    <div class="summary-value">{{ $derby['type'] }}</div>
                    <div style="font-size: 8.5px; color: #475569;">Max Entry: {{ $derby['max_entry'] }}</div>
                </td>
                <td style="width: 20%;">
                    <div class="summary-label">Total Match Slots</div>
                    <div class="summary-value" style="color: #1e40af;">{{ $schedule['total_fights'] }} Slots</div>
                    <div style="font-size: 8.5px; color: #475569;">Manual Entry Sheet</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Fights Table --}}
    <div class="table-section-title">Schedule of Matches (Manual Entry Sheet)</div>

    @if(count($fights) > 0)
        <table class="matches-table">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 6%;">Fight #</th>
                    <th colspan="3" class="th-left" style="width: 39%;">LEFT ENTRY</th>
                    <th rowspan="2" style="width: 6%;">Gap</th>
                    <th colspan="3" class="th-right" style="width: 39%;">RIGHT ENTRY</th>
                    <th rowspan="2" style="width: 10%;">Time</th>
                </tr>
                <tr>
                    <th class="th-left text-left" style="width: 23%;">Entry / Owner</th>
                    <th class="th-left" style="width: 8%;">Wing Band</th>
                    <th class="th-left" style="width: 8%;">Weight</th>
                    <th class="th-right" style="width: 8%;">Weight</th>
                    <th class="th-right" style="width: 8%;">Wing Band</th>
                    <th class="th-right text-left" style="width: 23%;">Entry / Owner</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fights as $fight)
                    <tr>
                        <td>
                            <span class="fight-num">{{ $fight['fight_number'] }}</span>
                        </td>
                        <td class="blank-cell"></td>
                        <td class="blank-cell"></td>
                        <td class="blank-cell"></td>
                        <td class="blank-cell" style="background-color: #f8fafc;"></td>
                        <td class="blank-cell"></td>
                        <td class="blank-cell"></td>
                        <td class="blank-cell"></td>
                        <td class="time-col">{{ $fight['start_time'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="no-fights">
            No fight slots available for this schedule.
        </div>
    @endif

    {{-- Footer --}}
    <div class="footer-note">
        <div class="footer-left">Generated: {{ $generated_at }} &bull; NTCSC Derby Management System &bull; Blank Match Schedule</div>
        <div class="footer-right">Schedule Ref: {{ $schedule['reference'] }}</div>
    </div>

</body>
</html>
