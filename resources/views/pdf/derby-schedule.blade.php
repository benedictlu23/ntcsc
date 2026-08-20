<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Fight Schedule - {{ $derby['title'] ?? 'Derby' }}</title>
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
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 5px 3px;
            text-align: center;
            border: 1px solid #0f172a;
        }

        .matches-table th.th-left {
            background-color: #1e3a8a;
            border-color: #1e3a8a;
        }

        .matches-table th.th-right {
            background-color: #1e293b;
            border-color: #1e293b;
        }

        .matches-table th.text-left {
            text-align: left;
            padding-left: 6px;
        }

        .matches-table td {
            padding: 5px 3px;
            font-size: 9px;
            border: 1px solid #cbd5e1;
            text-align: center;
            vertical-align: middle;
        }

        .matches-table td.text-left {
            text-align: left;
            padding-left: 6px;
        }

        .matches-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .fight-num {
            font-weight: 800;
            font-size: 11px;
            color: #0f172a;
        }

        .time-col {
            font-size: 8.5px;
            font-weight: 600;
            color: #334155;
            white-space: nowrap;
        }

        .entry-title {
            font-weight: 700;
            font-size: 9.5px;
            color: #0f172a;
            line-height: 1.2;
        }

        .owner-sub {
            font-size: 8px;
            color: #475569;
            margin-top: 1px;
        }

        .data-cell {
            font-weight: 600;
            color: #1e293b;
        }

        .gap-badge {
            font-weight: 700;
            font-size: 9.5px;
            color: #0f172a;
        }

        .gap-warning {
            color: #dc2626;
            font-weight: 800;
        }

        /* Color highlights */
        .hl-green {
            background-color: #f0fdf4 !important;
            border-left: 3px solid #16a34a !important;
        }
        .hl-red {
            background-color: #fef2f2 !important;
            border-left: 3px solid #dc2626 !important;
        }
        .hl-blue {
            background-color: #eff6ff !important;
            border-left: 3px solid #2563eb !important;
        }
        .hl-teal {
            background-color: #f0fdfa !important;
            border-left: 3px solid #0d9488 !important;
        }
        .hl-yellow {
            background-color: #fefce8 !important;
            border-left: 3px solid #ca8a04 !important;
        }
        .hl-orange {
            background-color: #fff7ed !important;
            border-left: 3px solid #ea580c !important;
        }
        .hl-gray {
            background-color: #f3f4f6 !important;
            border-left: 3px solid #4b5563 !important;
        }

        /* Notice Box */
        .notice-box {
            background-color: #f1f5f9;
            border: 1px dashed #94a3b8;
            border-radius: 4px;
            padding: 6px 10px;
            margin-bottom: 14px;
            font-size: 8.5px;
            color: #475569;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .notice-title {
            font-weight: 700;
            color: #1e293b;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        .notice-box ul {
            margin: 0;
            padding-left: 14px;
        }

        .notice-box li {
            margin-bottom: 1px;
        }

        /* Signatures */
        .signatures-container {
            margin-top: 10px;
            padding-top: 6px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signatures-table {
            width: 100%;
            border-collapse: collapse;
        }

        .signatures-table td {
            width: 33.33%;
            padding: 0 10px;
            text-align: center;
            vertical-align: bottom;
        }

        .sig-line {
            border-bottom: 1px solid #475569;
            height: 28px;
            margin-bottom: 4px;
        }

        .sig-label {
            font-size: 8.5px;
            font-weight: 700;
            color: #334155;
            text-transform: uppercase;
        }

        .sig-sub {
            font-size: 7.5px;
            color: #64748b;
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
                <div class="arena-name">NTCSC DERBY MANAGEMENT SYSTEM</div>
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
                <div class="report-badge">Official Fight Schedule</div>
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
                    <div class="summary-label">Total Scheduled</div>
                    <div class="summary-value" style="color: #1e40af;">{{ $schedule['total_fights'] }} Fights</div>
                    <div style="font-size: 8.5px; color: #475569;">Entries: {{ $derby['total_entries'] }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Fights Table --}}
    <div class="table-section-title">Schedule of Matches</div>

    @if(count($fights) > 0)
        <table class="matches-table">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 6%;">Fight #</th>
                    <th colspan="3" class="th-left" style="width: 37%;">LEFT ENTRY</th>
                    <th rowspan="2" style="width: 6%;">Gap</th>
                    <th colspan="3" class="th-right" style="width: 37%;">RIGHT ENTRY</th>
                    <th rowspan="2" style="width: 14%;">Time</th>
                </tr>
                <tr>
                    <th class="th-left text-left" style="width: 21%;">Entry / Owner</th>
                    <th class="th-left" style="width: 9%;">Wing Band</th>
                    <th class="th-left" style="width: 7%;">Weight</th>
                    <th class="th-right" style="width: 7%;">Weight</th>
                    <th class="th-right" style="width: 9%;">Wing Band</th>
                    <th class="th-right text-left" style="width: 21%;">Entry / Owner</th>
                </tr>
            </thead>
            <tbody>
                @foreach($fights as $fight)
                    @php
                        $hlClass = '';
                        if (!empty($fight['highlight'])) {
                            $color = strtolower($fight['highlight']);
                            $hlClass = "hl-{$color}";
                        }
                    @endphp
                    <tr class="{{ $hlClass }}">
                        <td>
                            <span class="fight-num">{{ $fight['fight_number'] }}</span>
                        </td>
                        <td class="text-left">
                            <div class="entry-title">{{ $fight['left_entry_name'] }}</div>
                            @if(!empty($fight['left_owner']))
                                <div class="owner-sub">{{ $fight['left_owner'] }} @if(!empty($fight['left_place'])) &bull; {{ $fight['left_place'] }} @endif</div>
                            @endif
                        </td>
                        <td class="data-cell">{{ $fight['left_wing_band'] }}</td>
                        <td class="data-cell">{{ $fight['left_weight'] }}</td>
                        <td>
                            <span class="gap-badge {{ $fight['weight_gap'] > 30 ? 'gap-warning' : '' }}">
                                {{ $fight['weight_gap'] }}
                            </span>
                        </td>
                        <td class="data-cell">{{ $fight['right_weight'] }}</td>
                        <td class="data-cell">{{ $fight['right_wing_band'] }}</td>
                        <td class="text-left">
                            <div class="entry-title">{{ $fight['right_entry_name'] }}</div>
                            @if(!empty($fight['right_owner']))
                                <div class="owner-sub">{{ $fight['right_owner'] }} @if(!empty($fight['right_place'])) &bull; {{ $fight['right_place'] }} @endif</div>
                            @endif
                        </td>
                        <td class="time-col">{{ $fight['start_time'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="no-fights">
            No scheduled fights found for this schedule.
        </div>
    @endif

    {{-- Reminders --}}
    <div class="notice-box">
        <div class="notice-title">Important Reminders for Handlers & Pit Officials</div>
        <ul>
            <li>Please be at the staging area at least <strong>5 fights before</strong> your assigned fight number.</li>
            <li>All wing bands and weights must be verified by match officials prior to pit entry.</li>
            <li>Any matching disputes or weight discrepancies must be reported immediately to the matchmaker.</li>
        </ul>
    </div>

    {{-- Signatures --}}
    <div class="signatures-container">
        <table class="signatures-table">
            <tr>
                <td>
                    <div class="sig-line"></div>
                    <div class="sig-label">Matchmaker / Pit Master</div>
                    <div class="sig-sub">Prepared & Certified Correct</div>
                </td>
                <td>
                    <div class="sig-line"></div>
                    <div class="sig-label">Pit Director / Arena Official</div>
                    <div class="sig-sub">Approved for Release</div>
                </td>
                <td>
                    <div class="sig-line"></div>
                    <div class="sig-label">Chief Pit Referee</div>
                    <div class="sig-sub">Attested</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="footer-note">
        <div class="footer-left">Generated on: {{ $generated_at }} &bull; Reference: {{ $schedule['reference'] }}</div>
        <div class="footer-right">NTCSC Derby Management System</div>
    </div>

</body>
</html>
