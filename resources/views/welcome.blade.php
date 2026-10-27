<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $arenaData['derby']['title'] ?? 'NTCSC Derby Arena' }} — Official Philippine Derby Live Scoring & Standings</title>
    <meta name="description" content="Official NTCSC Live Derby Arena Scoreboard, real-time match results, and championship standings following Philippine cockfighting derby standards.">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet" />

    <tallstackui:script />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans antialiased bg-slate-950 text-gray-100 min-h-screen selection:bg-amber-500 selection:text-slate-950 flex flex-col justify-between">

    {{-- Top Navigation Bar --}}
    <header class="sticky top-0 z-50 bg-slate-950/90 backdrop-blur-md border-b border-gray-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-4">
            {{-- Brand Logo --}}
            <a href="{{ route('welcome') }}" class="flex items-center gap-3 group">
                <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-gradient-to-br from-amber-500 to-red-600 flex items-center justify-center shadow-lg shadow-amber-500/20 group-hover:scale-105 transition">
                    <x-ts-icon icon="trophy" class="w-6 h-6 text-slate-950" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="text-lg sm:text-xl font-black tracking-tight text-white uppercase">NTCSC</span>
                        <span class="px-1.5 py-0.5 rounded text-[10px] font-black uppercase tracking-wider bg-amber-500/20 text-amber-400 border border-amber-500/30">
                            DERBY ARENA
                        </span>
                    </div>
                    <p class="text-[11px] text-gray-400 font-medium hidden sm:block">Championship Management & Live Scoring</p>
                </div>
            </a>

            {{-- Right Nav Actions --}}
            <nav class="flex items-center gap-2 sm:gap-3">
                @if($activeDerbyId)
                    <a href="{{ route('public.arena', ['derbyId' => $activeDerbyId]) }}" class="px-3 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 flex items-center gap-2 shadow-md shadow-amber-500/20 transition">
                        <x-ts-icon icon="tv" class="w-4 h-4" />
                        <span class="hidden sm:inline">Live</span> Scoreboard
                    </a>
                    <a href="{{ route('public.standings', ['derbyId' => $activeDerbyId]) }}" class="px-3 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-gray-900 hover:bg-gray-800 text-gray-200 border border-gray-700 transition">
                        Standings
                    </a>
                @endif

                @auth
                    <a href="{{ route('dashboard') }}" class="px-3 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-red-600/20 hover:bg-red-600/30 text-red-400 border border-red-600/30 transition flex items-center gap-1.5">
                        <x-ts-icon icon="squares-2x2" class="w-4 h-4" />
                        <span class="hidden sm:inline">Admin</span> Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}" class="px-3 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-gray-900 hover:bg-gray-800 text-gray-300 border border-gray-800 transition">
                        Staff Login
                    </a>
                @endauth
            </nav>
        </div>
    </header>

    {{-- Main Content Area --}}
    <main class="flex-grow">
        {{-- Hero Header Section --}}
        <section class="relative overflow-hidden pt-8 pb-12 sm:pt-12 sm:pb-16 border-b border-gray-900 bg-gradient-to-b from-slate-900/60 via-slate-950 to-slate-950">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
                <div class="flex flex-col md:flex-row md:items-end justify-between gap-6">
                    <div class="max-w-3xl space-y-3">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-red-500/10 border border-red-500/30 text-red-400 text-xs font-bold uppercase tracking-wider">
                            @if($arenaData && $arenaData['current_fight'])
                                <span class="w-2 h-2 rounded-full bg-red-500 animate-ping"></span>
                                Live Derby Arena in Progress
                            @elseif($arenaData)
                                <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                                Official Derby Certified Broadcast
                            @else
                                <span class="w-2 h-2 rounded-full bg-gray-500"></span>
                                Arena Standby
                            @endif
                        </div>

                        <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black text-white tracking-tight uppercase">
                            {{ $arenaData['derby']['title'] ?? 'National Cockers Derby Arena' }}
                        </h1>

                        <p class="text-sm sm:text-base text-gray-400 leading-relaxed">
                            Official Philippine standard cockfighting derby management. Standard scoring (<strong class="text-amber-400">1.0 Win</strong> &bull; <strong class="text-blue-400">0.5 Draw/BDL</strong> &bull; <strong class="text-gray-400">0.0 Loss</strong>), real-time ringside scoreboard, and certified championship standings.
                        </p>

                        @if($arenaData)
                            <div class="flex flex-wrap items-center gap-3 pt-2 text-xs sm:text-sm text-gray-300">
                                @if(!empty($arenaData['derby']['schedule']))
                                    <span class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-gray-900 border border-gray-800">
                                        <x-ts-icon icon="calendar" class="w-4 h-4 text-amber-400" />
                                        {{ \Carbon\Carbon::parse($arenaData['derby']['schedule'])->format('F d, Y') }}
                                    </span>
                                @endif
                                @if(!empty($arenaData['derby']['description']))
                                    <span class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-gray-900 border border-gray-800">
                                        <x-ts-icon icon="map-pin" class="w-4 h-4 text-amber-400" />
                                        {{ $arenaData['derby']['description'] }}
                                    </span>
                                @endif
                                <span class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-gray-900 border border-gray-800 font-mono text-gray-400">
                                    REF: {{ $arenaData['derby']['reference'] }}
                                </span>
                            </div>
                        @endif
                    </div>

                    {{-- Event Selector (if multiple derbies are published) --}}
                    @if($publishedDerbies && $publishedDerbies->count() > 1)
                        <div class="w-full md:w-auto">
                            <label for="derby-selector" class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5">
                                Select Event
                            </label>
                            <form method="GET" action="{{ route('welcome') }}">
                                <select id="derby-selector" name="derby_id" onchange="this.form.submit()" class="w-full md:w-64 bg-gray-900 border border-gray-700 text-white text-sm rounded-xl px-3 py-2 focus:ring-2 focus:ring-amber-500 focus:outline-none">
                                    @foreach($publishedDerbies as $pub)
                                        <option value="{{ $pub->id }}" {{ $activeDerbyId === $pub->id ? 'selected' : '' }}>
                                            {{ $pub->title }} ({{ $pub->reference }})
                                        </option>
                                    @endforeach
                                </select>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        @if($arenaData)
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 space-y-10">
                {{-- Live Fight & Next Fight Section --}}
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    {{-- Current Fight Card (8 Cols) --}}
                    <div class="lg:col-span-8 bg-gradient-to-b from-gray-900/90 to-slate-900/90 rounded-2xl border-2 border-gray-800 p-5 sm:p-7 shadow-2xl relative overflow-hidden">
                        <div class="flex items-center justify-between pb-4 mb-4 border-b border-gray-800">
                            <div class="flex items-center gap-3">
                                @if($arenaData['current_fight'])
                                    <span class="px-3.5 py-1 rounded-xl text-base sm:text-lg font-black tracking-wider bg-amber-500 text-slate-950 uppercase shadow-md flex items-center gap-1.5">
                                        <span class="w-2.5 h-2.5 rounded-full bg-slate-950 animate-ping"></span>
                                        FIGHT #{{ $arenaData['current_fight']['fight_number'] }}
                                    </span>
                                    <span class="text-xs sm:text-sm font-bold uppercase text-gray-400">
                                        Match #{{ $arenaData['current_fight']['match_number'] }} &bull; {{ $arenaData['current_fight']['category'] }}
                                    </span>
                                @else
                                    <span class="px-3 py-1 rounded-xl text-xs sm:text-sm font-bold bg-gray-800 text-gray-300 uppercase">
                                        Ringside Pit Arena
                                    </span>
                                @endif
                            </div>

                            <a href="{{ route('public.arena', ['derbyId' => $activeDerbyId]) }}" class="text-xs font-bold text-amber-400 hover:text-amber-300 flex items-center gap-1 transition">
                                Fullscreen Arena Mode &rarr;
                            </a>
                        </div>

                        @if($arenaData['current_fight'])
                            @php $cur = $arenaData['current_fight']; @endphp
                            {{-- LEFT vs RIGHT Matchup Visual --}}
                            <div class="grid grid-cols-1 sm:grid-cols-11 gap-4 items-center my-3">
                                {{-- LEFT FIGHTER (RED / MERON) --}}
                                <div class="sm:col-span-5 bg-red-950/30 rounded-xl p-4 border-2 border-red-500/40 relative overflow-hidden text-center sm:text-left">
                                    <div class="absolute top-0 right-0 bg-red-600 text-white text-[10px] font-black px-2.5 py-0.5 rounded-bl-lg uppercase tracking-wider">
                                        LEFT &bull; MERON
                                    </div>
                                    <div class="text-xs font-bold text-red-400 uppercase tracking-wide">
                                        Band #{{ $cur['left']['wing_band'] ?? '-' }}
                                    </div>
                                    <h2 class="text-xl sm:text-2xl font-black text-white uppercase mt-0.5 tracking-tight truncate">
                                        {{ $cur['left']['entry_name'] }}
                                    </h2>
                                    <p class="text-xs text-gray-400 truncate mt-0.5">
                                        Owner: <strong class="text-gray-200">{{ $cur['left']['owner'] }}</strong>
                                    </p>
                                    @if($cur['left']['weight'] && $cur['left']['weight'] !== '-')
                                        <div class="mt-2 text-xs font-mono text-red-300 bg-red-950/60 inline-block px-2 py-0.5 rounded border border-red-500/30">
                                            Wt: {{ $cur['left']['weight'] }}g
                                        </div>
                                    @endif
                                </div>

                                {{-- VS DIVIDER --}}
                                <div class="sm:col-span-1 text-center py-2 sm:py-0">
                                    <span class="text-2xl sm:text-3xl font-black italic text-amber-400 tracking-wider">
                                        VS
                                    </span>
                                </div>

                                {{-- RIGHT FIGHTER (BLUE / WALA) --}}
                                <div class="sm:col-span-5 bg-blue-950/30 rounded-xl p-4 border-2 border-blue-500/40 relative overflow-hidden text-center sm:text-right">
                                    <div class="absolute top-0 left-0 bg-blue-600 text-white text-[10px] font-black px-2.5 py-0.5 rounded-br-lg uppercase tracking-wider">
                                        RIGHT &bull; WALA
                                    </div>
                                    <div class="text-xs font-bold text-blue-400 uppercase tracking-wide">
                                        Band #{{ $cur['right']['wing_band'] ?? '-' }}
                                    </div>
                                    <h2 class="text-xl sm:text-2xl font-black text-white uppercase mt-0.5 tracking-tight truncate">
                                        {{ $cur['right']['entry_name'] }}
                                    </h2>
                                    <p class="text-xs text-gray-400 truncate mt-0.5">
                                        Owner: <strong class="text-gray-200">{{ $cur['right']['owner'] }}</strong>
                                    </p>
                                    @if($cur['right']['weight'] && $cur['right']['weight'] !== '-')
                                        <div class="mt-2 text-xs font-mono text-blue-300 bg-blue-950/60 inline-block px-2 py-0.5 rounded border border-blue-500/30">
                                            Wt: {{ $cur['right']['weight'] }}g
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @else
                            <div class="py-12 text-center text-gray-400 space-y-2">
                                <x-ts-icon icon="clock" class="w-12 h-12 mx-auto text-gray-600" />
                                <h2 class="text-lg font-bold text-gray-200">No Fight Currently Active in the Pit</h2>
                                <p class="text-xs text-gray-500 max-w-md mx-auto">
                                    Matches are queued in order. Review the schedule or standings below for upcoming pairings.
                                </p>
                            </div>
                        @endif

                        {{-- Next Up Preview --}}
                        @if($arenaData['next_fight'])
                            @php $nx = $arenaData['next_fight']; @endphp
                            <div class="mt-4 pt-3 border-t border-gray-800 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-gray-400">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded bg-gray-800 font-bold text-gray-300 uppercase tracking-wider text-[11px]">
                                        ON DECK &bull; FIGHT #{{ $nx['fight_number'] }}
                                    </span>
                                    <span class="font-semibold text-gray-300 truncate max-w-xs">
                                        {{ $nx['left']['entry_name'] }} <span class="text-amber-400 italic">vs</span> {{ $nx['right']['entry_name'] }}
                                    </span>
                                </div>
                                <span class="text-[11px] font-mono text-gray-500">
                                    {{ $nx['category'] }}
                                </span>
                            </div>
                        @endif
                    </div>

                    {{-- Recent Results Sidebar (4 Cols) --}}
                    <div class="lg:col-span-4 bg-slate-900/80 rounded-2xl border border-gray-800 p-5 shadow-xl space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-gray-800">
                            <h3 class="text-xs font-black uppercase tracking-wider text-gray-300 flex items-center gap-2">
                                <x-ts-icon icon="check-circle" class="w-4 h-4 text-emerald-400" />
                                Certified Fight Results
                            </h3>
                            <span class="text-[10px] text-gray-500 uppercase font-mono">Latest Official</span>
                        </div>

                        @if(!empty($arenaData['latest_results']))
                            <div class="space-y-2.5">
                                @foreach(array_slice($arenaData['latest_results'], 0, 5) as $res)
                                    <div class="p-2.5 rounded-xl bg-gray-950/70 border border-gray-800/80 hover:border-gray-700 transition">
                                        <div class="flex items-center justify-between text-xs mb-1">
                                            <span class="font-bold text-amber-400">Match #{{ $res['match_number'] }}</span>
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-black uppercase
                                                @if($res['winning_position'] === 'LEFT') bg-red-600 text-white
                                                @elseif($res['winning_position'] === 'RIGHT') bg-blue-600 text-white
                                                @elseif($res['winning_position'] === 'DRAW') bg-yellow-500 text-slate-950
                                                @else bg-gray-700 text-gray-300
                                                @endif">
                                                {{ $res['winning_position'] }}
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-gray-300 truncate">
                                            {{ $res['left_entry'] }} <span class="text-gray-500 italic">vs</span> {{ $res['right_entry'] }}
                                        </div>
                                        @if($res['fight_duration_seconds'])
                                            <div class="text-[10px] text-gray-500 font-mono mt-1">
                                                Kill Time: {{ $res['fight_duration_seconds'] }}s
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="py-8 text-center text-xs text-gray-500">
                                No certified fight results recorded yet.
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Leaderboard & Championship Standings Preview --}}
                <div class="bg-slate-900/80 rounded-2xl border border-gray-800 p-5 sm:p-7 shadow-xl space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-gray-800">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-base sm:text-lg font-black uppercase text-white tracking-tight">
                                    Official Championship Leaderboard
                                </span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-black bg-amber-500/20 text-amber-400 border border-amber-500/30 uppercase">
                                    Top Rankings
                                </span>
                            </div>
                            <p class="text-xs text-gray-400 mt-0.5">
                                Philippine Derby Scoring Standard: Win = 1.0 &bull; Draw/BDL = 0.5 &bull; Loss = 0.0 &bull; Co-champions share rank.
                            </p>
                        </div>

                        <a href="{{ route('public.standings', ['derbyId' => $activeDerbyId]) }}" class="px-4 py-2 rounded-xl text-xs sm:text-sm font-bold bg-gray-800 hover:bg-gray-700 text-amber-400 border border-gray-700 flex items-center gap-2 transition w-fit">
                            <span>View All Standings</span>
                            <x-ts-icon icon="arrow-right" class="w-4 h-4" />
                        </a>
                    </div>

                    @if(!empty($arenaData['standings']))
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs sm:text-sm">
                                <thead class="bg-gray-950/80 text-[11px] uppercase font-black tracking-wider text-gray-400 border-b border-gray-800">
                                    <tr>
                                        <th class="px-4 py-3">Rank</th>
                                        <th class="px-4 py-3">Entry Name</th>
                                        <th class="px-4 py-3">Owner / Handler</th>
                                        <th class="px-4 py-3 text-center">Fights</th>
                                        <th class="px-4 py-3 text-center">W - L - D</th>
                                        <th class="px-4 py-3 text-right">Total Points</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-800/80">
                                    @foreach(array_slice($arenaData['standings'], 0, 5) as $entry)
                                        <tr class="hover:bg-gray-800/40 transition">
                                            <td class="px-4 py-3.5 whitespace-nowrap">
                                                @if($entry['rank'] === 1)
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-black bg-amber-500 text-slate-950 shadow-sm">
                                                        <x-ts-icon icon="trophy" class="w-3.5 h-3.5" /> 1ST
                                                    </span>
                                                @elseif($entry['rank'] === 2)
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-black bg-gray-300 text-slate-950 shadow-sm">
                                                        2ND
                                                    </span>
                                                @elseif($entry['rank'] === 3)
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-black bg-amber-700 text-white shadow-sm">
                                                        3RD
                                                    </span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded text-xs font-bold text-gray-400 bg-gray-900 border border-gray-800">
                                                        #{{ $entry['rank'] }}
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3.5 font-bold text-white uppercase">
                                                {{ $entry['entry_name'] }}
                                            </td>
                                            <td class="px-4 py-3.5 text-gray-300">
                                                {{ $entry['owner'] }}
                                            </td>
                                            <td class="px-4 py-3.5 text-center font-mono text-gray-300">
                                                {{ $entry['fights_count'] }}
                                            </td>
                                            <td class="px-4 py-3.5 text-center font-mono text-xs text-gray-300">
                                                <span class="text-emerald-400 font-bold">{{ $entry['wins'] }}</span> - 
                                                <span class="text-red-400 font-bold">{{ $entry['losses'] }}</span> - 
                                                <span class="text-blue-400 font-bold">{{ $entry['draws'] }}</span>
                                            </td>
                                            <td class="px-4 py-3.5 text-right font-mono font-black text-base text-amber-400">
                                                {{ number_format($entry['points'], 1) }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="py-10 text-center text-gray-500 text-xs">
                            No active participants registered for this event yet.
                        </div>
                    @endif
                </div>
            </div>
        @else
            {{-- Offline / No Published Derby Banner --}}
            <div class="max-w-4xl mx-auto px-4 py-16 sm:py-24 text-center space-y-6">
                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-gray-900 border border-gray-800 flex items-center justify-center mx-auto text-amber-400">
                    <x-ts-icon icon="exclamation-triangle" class="w-8 h-8 sm:w-10 sm:h-10" />
                </div>
                <div class="space-y-2">
                    <h2 class="text-2xl sm:text-3xl font-black text-white uppercase tracking-tight">
                        No Active Derby Broadcast In Progress
                    </h2>
                    <p class="text-sm text-gray-400 max-w-lg mx-auto">
                        Official derby broadcasts and ringside scoring will appear automatically when published by arena administrators.
                    </p>
                </div>

                <div class="pt-4 flex flex-wrap items-center justify-center gap-4">
                    <a href="{{ route('login') }}" class="px-5 py-2.5 rounded-xl text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 shadow-lg shadow-amber-500/20 transition">
                        Official Staff Sign-In &rarr;
                    </a>
                </div>
            </div>
        @endif

        {{-- Feature Cards / Rules Section --}}
        <section class="border-t border-gray-900 bg-slate-950 py-12 sm:py-16">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-3xl mx-auto mb-10 space-y-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-amber-400">Standardized Regulations</span>
                    <h2 class="text-2xl sm:text-3xl font-black text-white uppercase tracking-tight">
                        Built for Philippine Cockfighting Standards
                    </h2>
                    <p class="text-xs sm:text-sm text-gray-400">
                        Compliant with National Federation (FIGBA Bakbakan, World Slasher Cup) championship tournament guidelines.
                    </p>
                </div>

                {{-- <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="p-6 rounded-2xl bg-slate-900/60 border border-gray-800 space-y-3">
                        <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
                            <x-ts-icon icon="star" class="w-5 h-5" />
                        </div>
                        <h3 class="text-base font-bold text-white uppercase">Official Point System</h3>
                        <p class="text-xs text-gray-400 leading-relaxed">
                            Full Win awards 1.0 point, Tabla/BDL awards 0.5 points, Loss awards 0.0 points. Tied points automatically share championship ranks and equal prize pool shares.
                        </p>
                    </div>

                    <div class="p-6 rounded-2xl bg-slate-900/60 border border-gray-800 space-y-3">
                        <div class="w-10 h-10 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center text-red-400">
                            <x-ts-icon icon="tv" class="w-5 h-5" />
                        </div>
                        <h3 class="text-base font-bold text-white uppercase">Arena LED Ringside Display</h3>
                        <p class="text-xs text-gray-400 leading-relaxed">
                            Ultra high-contrast dark scoreboard designed specifically for stadium jumbotrons, pit display walls, and live streaming overlays with 5-second auto updates.
                        </p>
                    </div>

                    <div class="p-6 rounded-2xl bg-slate-900/60 border border-gray-800 space-y-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
                            <x-ts-icon icon="shield-check" class="w-5 h-5" />
                        </div>
                        <h3 class="text-base font-bold text-white uppercase">Audited & Tamper-Evident</h3>
                        <p class="text-xs text-gray-400 leading-relaxed">
                            Every recorded result, correction, and dispute is permanently timestamped with strict administrative audit trails. Public screens only display verified results.
                        </p>
                    </div>
                </div> --}}
            </div>
        </section>
    </main>

    {{-- Footer --}}
    <footer class="border-t border-gray-900 bg-slate-950 py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-gray-500">
            <div class="flex items-center gap-2">
                <span class="font-bold text-gray-400 uppercase">NTCSC Derby Arena System</span>
                <span>&bull;</span>
                <span>Official Scoring & Tournament Operations</span>
            </div>
            <div>
                &copy; {{ date('Y') }} NTCSC. All rights reserved.
            </div>
        </div>
    </footer>

    @if(isset($activeDerbyId) && $activeDerbyId)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                if (window.Echo) {
                    window.Echo.channel('derby.{{ $activeDerbyId }}')
                        .listen('.DerbyScoringUpdated', (e) => {
                            console.log('Realtime derby update received via Reverb:', e);
                            const jitter = Math.floor(Math.random() * 1000);
                            setTimeout(() => {
                                window.location.reload();
                            }, jitter);
                        });
                }
            });
        </script>
    @endif
</body>
</html>
