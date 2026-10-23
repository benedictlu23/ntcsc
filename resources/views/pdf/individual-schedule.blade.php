<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Individual Entries Schedule - {{ $derby['title'] ?? 'Derby' }}</title>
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
            font-size: 12.5px;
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
            font-size: 9.5px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 3px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 3px;
        }

        .ref-pill {
            font-family: 'Courier New', Courier, monospace;
            font-size: 9.5px;
            font-weight: 700;
            color: #334155;
        }

        /* Summary Banner */
        .summary-banner {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 4px solid #2563eb;
            border-radius: 3px;
            padding: 6px 10px;
            margin-bottom: 10px;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }

        .summary-table td {
            padding: 1px 4px;
            vertical-align: middle;
        }

        .summary-label {
            font-size: 8.5px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
        }

        .summary-value {
            font-size: 10px;
            font-weight: 700;
            color: #0f172a;
        }

        /* Program Table */
        .program-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .program-table thead {
            display: table-header-group;
        }

        .program-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .program-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 5px 6px;
            border: 1px solid #0f172a;
            text-align: center;
        }

        .program-table th.col-entry {
            text-align: left;
            padding-left: 8px;
            width: 36%;
        }

        .program-table th.col-cat {
            width: 12%;
        }

        .program-table th.col-fn {
            width: 12%;
        }

        .program-table th.col-wt {
            width: 14%;
        }

        .program-table th.col-wb {
            width: 14%;
        }

        .program-table th.col-lb {
            width: 12%;
        }

        .program-table td {
            border: 1px solid #94a3b8;
            padding: 4.5px 6px;
            font-size: 9.5px;
            vertical-align: middle;
        }

        .entry-name-cell {
            text-align: left;
            padding-left: 8px;
            background-color: #ffffff;
            vertical-align: middle;
            border-right: 1px solid #94a3b8;
        }

        .entry-name-title {
            font-size: 10px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.2px;
            line-height: 1.25;
        }

        .entry-owner-sub {
            font-size: 8px;
            font-weight: 600;
            color: #64748b;
            margin-top: 1px;
        }

        .cell-fn {
            text-align: center;
            font-weight: 800;
            font-size: 10px;
            color: #0f172a;
        }

        .cell-wt {
            text-align: center;
            font-weight: 600;
            color: #1e293b;
        }

        .cell-wb {
            text-align: center;
            font-weight: 600;
            color: #1e293b;
        }

        .cell-lb {
            text-align: center;
            color: #64748b;
        }

        .entry-divider-row td {
            border-bottom: 1.5px solid #475569;
        }

        .footer-note {
            margin-top: 10px;
            border-top: 1px solid #cbd5e1;
            padding-top: 5px;
            font-size: 8px;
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

        .no-records {
            padding: 20px;
            text-align: center;
            color: #64748b;
            font-style: italic;
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
        }
    </style>
</head>
<body>

    {{-- Header --}}
    <div class="header-container">
        <div class="header-top">
            <div class="header-left">
                <div class="arena-name">NEW TAGUM CITY SPORTS CENTER</div>
                <div class="derby-title">{{ $derby['title'] ?? 'Derby' }}</div>
                <div class="derby-meta">
                    {{ $derby['type'] ?? 'N/A' }} &bull; 
                    Date: <strong>{{ $schedule['date'] ?? 'N/A' }}</strong> &bull; 
                    Start Time: <strong>{{ $schedule['time'] ?? 'N/A' }}</strong>
                    @if(!empty($schedule['game_per_hour']))
                        &bull; Games/Hr: <strong>{{ $schedule['game_per_hour'] }}</strong>
                    @endif
                    @if(!empty($schedule['min_interval']))
                        &bull; Min Interval: <strong>{{ $schedule['min_interval'] }}</strong>
                    @endif
                </div>
            </div>
            <div class="header-right">
                <div class="report-badge">Individual Schedule</div>
                <div class="ref-pill">Ref: {{ $schedule['reference'] ?? 'SCH' }}</div>
            </div>
        </div>
    </div>

    {{-- Summary Bar --}}
    <div class="summary-banner">
        <table class="summary-table">
            <tr>
                <td style="width: 25%;">
                    <span class="summary-label">Total Entries:</span>
                    <strong class="summary-value">{{ count($entries) }}</strong>
                </td>
                <td style="width: 25%;">
                    <span class="summary-label">Total Cocks:</span>
                    <strong class="summary-value">{{ array_sum(array_column($entries, 'total_entries')) }}</strong>
                </td>
                <td style="width: 25%;">
                    <span class="summary-label">Scheduled Fights:</span>
                    <strong class="summary-value" style="color: #1e40af;">{{ array_sum(array_column($entries, 'total_fights')) }}</strong>
                </td>
                <td style="width: 25%; text-align: right;">
                    <span class="summary-label">Status:</span>
                    <strong class="summary-value">{{ $schedule['status'] ?? 'N/A' }}</strong>
                </td>
            </tr>
        </table>
    </div>

    {{-- Entries Table Matching Physical Program Format --}}
    @if(count($entries) > 0)
        <table class="program-table">
            <thead>
                <tr>
                    <th class="col-entry">ENTRY NAME</th>
                    <th class="col-cat">CATEGORY</th>
                    <th class="col-fn">FN</th>
                    <th class="col-wt">WT.</th>
                    <th class="col-wb">WB</th>
                    <th class="col-lb">LB</th>
                </tr>
            </thead>
            <tbody>
                @foreach($entries as $entry)
                    @php
                        $cocks = $entry['cocks'] ?? [];
                        $cockCount = count($cocks);
                    @endphp

                    @if($cockCount > 0)
                        @foreach($cocks as $index => $cock)
                            <tr class="{{ $index === $cockCount - 1 ? 'entry-divider-row' : '' }}">
                                @if($index === 0)
                                    <td rowspan="{{ $cockCount }}" class="entry-name-cell">
                                        <div class="entry-name-title">{{ $entry['entry_name'] }}</div>
                                        @if(!empty($entry['owner']))
                                            <div class="entry-owner-sub">
                                                {{ $entry['owner'] }}
                                                @if(!empty($entry['place'])) &bull; {{ $entry['place'] }} @endif
                                            </div>
                                        @endif
                                    </td>
                                @endif
                                <td style="text-align: center; vertical-align: middle; font-size: 8.5px; font-weight: 700; color: #1e3a8a; border-right: 1px solid #cbd5e1;">
                                    {{ strtoupper($cock['category'] ?? '-') }}
                                </td>
                                <td class="cell-fn">{{ $cock['fight_number'] ?? '-' }}</td>
                                <td class="cell-wt">{{ $cock['weight'] ?? '-' }}</td>
                                <td class="cell-wb">{{ $cock['wing_band'] ?? '-' }}</td>
                                <td class="cell-lb">{{ $cock['leg_band'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    @else
                        <tr class="entry-divider-row">
                            <td class="entry-name-cell">
                                <div class="entry-name-title">{{ $entry['entry_name'] }}</div>
                                @if(!empty($entry['owner']))
                                    <div class="entry-owner-sub">
                                        {{ $entry['owner'] }}
                                        @if(!empty($entry['place'])) &bull; {{ $entry['place'] }} @endif
                                    </div>
                                @endif
                            </td>
                            <td style="text-align: center; vertical-align: middle; font-weight: 800; color: #1e3a8a;">
                                {{ strtoupper($entry['category'] ?? '-') }}
                            </td>
                            <td class="cell-fn">-</td>
                            <td class="cell-wt">-</td>
                            <td class="cell-wb">-</td>
                            <td class="cell-lb"></td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @else
        <div class="no-records">
            No registered entries found for this schedule.
        </div>
    @endif

    {{-- Footer --}}
    <div class="footer-note">
        <div class="footer-left">Generated: {{ $generated_at }} &bull; NTCSC Derby Management System</div>
        <div class="footer-right">Schedule Ref: {{ $schedule['reference'] ?? 'SCH' }}</div>
    </div>

</body>
</html>
