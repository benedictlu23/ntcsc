<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Individual Fight Schedule - {{ $derby['title'] ?? 'Derby' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 15mm 15mm 15mm;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #1a202c;
            font-size: 11px;
            line-height: 1.4;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
        }

        .entry-slip {
            page-break-after: always;
            break-after: page;
            min-height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .entry-slip:last-child {
            page-break-after: avoid;
            break-after: avoid;
        }

        .header-container {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 12px;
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
            font-size: 9.5px;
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

        /* Entry Information Banner */
        .entry-banner {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 5px solid #2563eb;
            border-radius: 4px;
            padding: 10px 12px;
            margin-bottom: 14px;
        }

        .entry-banner-table {
            width: 100%;
            border-collapse: collapse;
        }

        .entry-banner-table td {
            padding: 2px 4px;
            vertical-align: top;
        }

        .entry-label {
            font-size: 9px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .entry-value-primary {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
        }

        .entry-value {
            font-size: 11px;
            font-weight: 700;
            color: #1e293b;
        }

        /* Match Table */
        .table-section-title {
            font-size: 10.5px;
            font-weight: 700;
            color: #334155;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0 0 6px 0;
        }

        .matches-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        .matches-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 6px 5px;
            text-align: center;
            border: 1px solid #0f172a;
        }

        .matches-table th.text-left {
            text-align: left;
        }

        .matches-table td {
            padding: 6px 5px;
            font-size: 10px;
            border: 1px solid #cbd5e1;
            text-align: center;
            vertical-align: middle;
        }

        .matches-table td.text-left {
            text-align: left;
        }

        .matches-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .matches-table .fight-num {
            font-weight: 800;
            font-size: 12px;
            color: #0f172a;
        }

        .matches-table .time-col {
            font-size: 9.5px;
            font-weight: 600;
            color: #334155;
            white-space: nowrap;
        }

        .matches-table .side-tag {
            display: inline-block;
            padding: 2px 5px;
            font-size: 8.5px;
            font-weight: 700;
            border-radius: 3px;
            text-transform: uppercase;
        }

        .side-left {
            background-color: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .side-right {
            background-color: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .matches-table .my-data {
            font-weight: 700;
            color: #0f172a;
        }

        .matches-table .opp-entry-name {
            font-weight: 700;
            color: #0f172a;
        }

        .matches-table .opp-owner {
            font-size: 8.5px;
            color: #64748b;
        }

        .gap-badge {
            font-weight: 700;
            font-size: 10px;
        }

        .gap-warning {
            color: #dc2626;
            font-weight: 800;
        }

        /* Instructions & Rules notice */
        .notice-box {
            background-color: #f1f5f9;
            border: 1px dashed #94a3b8;
            border-radius: 4px;
            padding: 8px 10px;
            margin-bottom: 18px;
            font-size: 9px;
            color: #475569;
        }

        .notice-title {
            font-weight: 700;
            color: #1e293b;
            text-transform: uppercase;
            margin-bottom: 3px;
        }

        .notice-box ul {
            margin: 0;
            padding-left: 15px;
        }

        .notice-box li {
            margin-bottom: 2px;
        }

        /* Signatures footer */
        .signatures-container {
            margin-top: 15px;
            padding-top: 10px;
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
            height: 32px;
            margin-bottom: 4px;
        }

        .sig-label {
            font-size: 9px;
            font-weight: 700;
            color: #334155;
            text-transform: uppercase;
        }

        .sig-sub {
            font-size: 8px;
            color: #64748b;
        }

        .footer-note {
            margin-top: 12px;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
            font-size: 8px;
            color: #94a3b8;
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

@forelse($entries as $entryData)
    <div class="entry-slip">
        <div>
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
                        <div class="report-badge">Individual Schedule</div>
                        <div class="ref-pill">Ref: {{ $schedule['reference'] }}</div>
                    </div>
                </div>
            </div>

            {{-- Entry Banner --}}
            <div class="entry-banner">
                <table class="entry-banner-table">
                    <tr>
                        <td style="width: 45%;">
                            <div class="entry-label">Entry Name</div>
                            <div class="entry-value-primary">{{ $entryData['entry_name'] }}</div>
                        </td>
                        <td style="width: 30%;">
                            <div class="entry-label">Owner / Handler</div>
                            <div class="entry-value">{{ $entryData['owner'] ?? '-' }}</div>
                        </td>
                        <td style="width: 25%;">
                            <div class="entry-label">Place / Origin</div>
                            <div class="entry-value">{{ $entryData['place'] ?? '-' }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding-top: 6px;">
                            <span class="entry-label">Registered Cocks:</span>
                            <strong>{{ $entryData['total_entries'] }}</strong>
                        </td>
                        <td style="padding-top: 6px;">
                            <span class="entry-label">Scheduled Fights:</span>
                            <strong style="color: #1e40af;">{{ $entryData['total_fights'] }}</strong>
                        </td>
                        <td style="padding-top: 6px;">
                            <span class="entry-label">Status:</span>
                            <strong>{{ $schedule['status'] }}</strong>
                        </td>
                    </tr>
                </table>
            </div>

            {{-- Fights Table --}}
            <div class="table-section-title">Assigned Match-Ups & Schedule</div>

            @if(count($entryData['fights']) > 0)
                <table class="matches-table">
                    <thead>
                        <tr>
                            <th style="width: 7%;">Fight #</th>
                            <th style="width: 10%;">Time</th>
                            <th style="width: 8%;">Side</th>
                            <th style="width: 11%;">Wing Band</th>
                            <th style="width: 9%;">Weight</th>
                            <th style="width: 25%;" class="text-left">Opponent Entry</th>
                            <th style="width: 11%;">Opp. WB</th>
                            <th style="width: 9%;">Opp. Wt</th>
                            <th style="width: 10%;">Gap</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($entryData['fights'] as $fight)
                            <tr>
                                <td>
                                    <span class="fight-num">{{ $fight['fight_number'] }}</span>
                                </td>
                                <td class="time-col">{{ $fight['start_time'] }}</td>
                                <td>
                                    <span class="side-tag {{ $fight['position'] === 'LEFT' ? 'side-left' : 'side-right' }}">
                                        {{ $fight['position'] }}
                                    </span>
                                </td>
                                <td class="my-data">{{ $fight['wing_band'] }}</td>
                                <td class="my-data">{{ $fight['weight'] }}</td>
                                <td class="text-left">
                                    <div class="opp-entry-name">{{ $fight['opponent_entry'] }}</div>
                                    <div class="opp-owner">{{ $fight['opponent_owner'] }} @if(!empty($fight['opponent_place'])) &bull; {{ $fight['opponent_place'] }} @endif</div>
                                </td>
                                <td>{{ $fight['opponent_wing_band'] }}</td>
                                <td>{{ $fight['opponent_weight'] }}</td>
                                <td>
                                    <span class="gap-badge {{ $fight['weight_gap'] > 30 ? 'gap-warning' : '' }}">
                                        {{ $fight['weight_gap'] }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="no-fights">
                    No scheduled fights assigned for this entry yet.
                </div>
            @endif

            {{-- Instructions --}}
            <div class="notice-box">
                <div class="notice-title">Important Reminders for Handlers / Owners</div>
                <ul>
                    <li>Please be at the holding / matching area at least <strong>5 fights before</strong> your scheduled fight number.</li>
                    <li>Verify all wing bands and weights with the pit officials before entering the pit arena.</li>
                    <li>No gaffing or tape changes are permitted without official matchmaker supervision.</li>
                </ul>
            </div>
        </div>

        {{-- Signatures --}}
        <div>
            <div class="signatures-container">
                <table class="signatures-table">
                    <tr>
                        <td>
                            <div class="sig-line"></div>
                            <div class="sig-label">Entry Owner / Handler</div>
                            <div class="sig-sub">Conforme / Signature</div>
                        </td>
                        <td>
                            <div class="sig-line"></div>
                            <div class="sig-label">Matchmaker / Pit Master</div>
                            <div class="sig-sub">Certified Correct</div>
                        </td>
                        <td>
                            <div class="sig-line"></div>
                            <div class="sig-label">Pit Director / Arena Official</div>
                            <div class="sig-sub">Approved</div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="footer-note">
                <div class="footer-left">Generated on: {{ $generated_at }} &bull; Reference: {{ $schedule['reference'] }}</div>
                <div class="footer-right">Entry: {{ $entryData['entry_name'] }}</div>
            </div>
        </div>
    </div>
@empty
    <div class="entry-slip">
        <div class="header-container">
            <div class="arena-name">NTCSC DERBY MANAGEMENT SYSTEM</div>
            <div class="derby-title">{{ $derby['title'] ?? 'Derby' }}</div>
        </div>
        <div class="no-fights">
            No entries or scheduled fights found for this schedule.
        </div>
    </div>
@endforelse

</body>
</html>
