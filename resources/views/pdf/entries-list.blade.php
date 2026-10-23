<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>All Registered Entries - {{ $derby['title'] ?? 'Derby' }}</title>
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
            padding: 2px 6px;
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

        .entries-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .entries-table thead {
            display: table-header-group;
        }

        .entries-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .entries-table th {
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

        .entries-table th.col-entry {
            text-align: left;
            padding-left: 8px;
            width: 38%;
        }

        .entries-table th.col-wt {
            width: 15%;
        }

        .entries-table th.col-wb {
            width: 15%;
        }

        .entries-table th.col-cat {
            width: 16%;
        }

        .entries-table th.col-lb {
            width: 16%;
        }

        .entries-table td {
            border: 1px solid #94a3b8;
            padding: 5px 6px;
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
            font-size: 10.5px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.2px;
            line-height: 1.25;
        }

        .entry-owner-sub {
            font-size: 8.5px;
            font-weight: 600;
            color: #64748b;
            margin-top: 1px;
        }

        .cell-wt {
            text-align: center;
            font-weight: 700;
            color: #0f172a;
        }

        .cell-wb {
            text-align: center;
            font-family: 'Courier New', Courier, monospace;
            font-weight: 700;
            color: #334155;
        }

        .cell-cat {
            text-align: center;
            font-weight: 800;
            font-size: 8.5px;
            color: #1e3a8a;
            text-transform: uppercase;
        }

        .cell-lb {
            text-align: center;
            background-color: #fafafa;
        }

        .entry-divider-row td {
            border-bottom: 2px solid #64748b;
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
                <div class="derby-title">{{ $derby['title'] ?? 'Derby Event' }}</div>
                <div class="derby-meta">
                    Type: <strong>{{ $derby['type'] ?? 'N/A' }}</strong> &bull; 
                    Schedule: <strong>{{ $derby['schedule'] ?? 'N/A' }}</strong>
                    @if(!empty($derby['max_entry']))
                        &bull; Max Entries/Participant: <strong>{{ $derby['max_entry'] }}</strong>
                    @endif
                </div>
            </div>
            <div class="header-right">
                <div class="report-badge">Official Entries List</div>
                <div style="font-size: 8.5px; color: #475569; margin-top: 2px;">Date: {{ $generated_at }}</div>
            </div>
        </div>
    </div>

    {{-- Summary Bar --}}
    <div class="summary-banner">
        <table class="summary-table">
            <tr>
                <td style="width: 35%;">
                    <span class="summary-label">Derby:</span>
                    <strong class="summary-value">{{ $derby['title'] ?? 'N/A' }}</strong>
                </td>
                <td style="width: 25%;">
                    <span class="summary-label">Total Registered Entries:</span>
                    <strong class="summary-value" style="color: #1e40af;">{{ $total_entries }}</strong>
                </td>
                <td style="width: 20%;">
                    <span class="summary-label">Derby Type:</span>
                    <strong class="summary-value">{{ $derby['type'] ?? 'N/A' }}</strong>
                </td>
                <td style="width: 20%; text-align: right;">
                    <span class="summary-label">Event Date:</span>
                    <strong class="summary-value">{{ $derby['schedule'] ?? 'N/A' }}</strong>
                </td>
            </tr>
        </table>
    </div>

    {{-- Entries Table Strictly One Row Per Entry Detail --}}
    @if(count($entries) > 0)
        <table class="entries-table">
            <thead>
                <tr>
                    <th class="col-entry">ENTRY NAME</th>
                    <th class="col-wt">WEIGHT</th>
                    <th class="col-wb">WING BAND</th>
                    <th class="col-cat">CATEGORY</th>
                    <th class="col-lb">LEG BAND</th>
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
                                <td class="cell-wt">{{ $cock['weight'] ?? '-' }}</td>
                                <td class="cell-wb">{{ $cock['wing_band'] ?? '-' }}</td>
                                <td class="cell-cat">{{ strtoupper($cock['category'] ?? '-') }}</td>
                                <td class="cell-lb"></td>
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
                            <td class="cell-wt">-</td>
                            <td class="cell-wb">-</td>
                            <td class="cell-cat">-</td>
                            <td class="cell-lb"></td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @else
        <div class="no-records">
            No registered entries found for this derby.
        </div>
    @endif

    {{-- Footer --}}
    <div class="footer-note">
        <div class="footer-left">Generated: {{ $generated_at }} &bull; NTCSC Derby Management System</div>
        <div class="footer-right">Total: {{ $total_entries }} Registered Entries</div>
    </div>

</body>
</html>
