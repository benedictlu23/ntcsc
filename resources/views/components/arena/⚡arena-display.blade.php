<?php

use App\Services\Scoring\DerbyScoringService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

new #[Layout('layouts.public-arena')] class extends Component
{
    public ?int $derbyId = null;

    public function mount(?int $derbyId = null): void
    {
        $service = app(DerbyScoringService::class);

        if ($derbyId) {
            $this->derbyId = $derbyId;
        } else {
            $published = $service->getPublishedDerbies();
            $this->derbyId = $published->first()?->id;
        }
    }
    #[Computed]
    public function arenaData()
    {
        if (! $this->derbyId) {
            return null;
        }

        $service = app(DerbyScoringService::class);

        return $service->getPublicArenaData($this->derbyId);
    }
}; ?>

<div 
    x-data 
    x-init="if (window.Echo && {{ $derbyId ? $derbyId : 'null' }}) {
        window.Echo.channel('derby.{{ $derbyId }}').listen('.DerbyScoringUpdated', () => {
            const jitter = Math.floor(Math.random() * 800);
            setTimeout(() => { $wire.$refresh(); }, jitter);
        });
    }"
    wire:poll.60s 
    class="min-h-screen bg-slate-950 text-white flex flex-col justify-between p-4 sm:p-6 lg:p-8"
>
    @if($this->arenaData)
        @php
            $d = $this->arenaData['derby'];
            $rules = $this->arenaData['rules'];
            $current = $this->arenaData['current_fight'];
            $next = $this->arenaData['next_fight'];
            $standings = array_slice($this->arenaData['standings'], 0, 8);
            $latest = $this->arenaData['latest_results'];
            $arenaState = $this->arenaData['arena_state'] ?? null;
        @endphp

        {{-- Arena Header --}}
        <header class="flex flex-col sm:flex-row items-center justify-between gap-4 pb-4 border-b border-gray-800">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-amber-500/20 border border-amber-500/40 flex items-center justify-center">
                    <x-ts-icon icon="trophy" class="w-6 h-6 sm:w-7 sm:h-7 text-amber-400" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="px-2 py-0.5 rounded text-[10px] sm:text-xs font-black uppercase tracking-wider bg-red-600 text-white flex items-center gap-1.5 animate-pulse">
                            <span class="w-2 h-2 rounded-full bg-white"></span> LIVE ARENA
                        </span>
                        <span class="px-2 py-0.5 rounded text-[10px] sm:text-xs font-black uppercase tracking-wider bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span> REVERB REALTIME
                        </span>
                        <span class="text-xs text-gray-400 font-mono">{{ $d['reference'] }}</span>
                    </div>
                    <h1 class="text-xl sm:text-2xl lg:text-3xl font-black text-white uppercase tracking-tight mt-0.5">
                        {{ $d['title'] }}
                    </h1>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <a href="{{ route('public.standings', ['derbyId' => $derbyId]) }}" class="px-3 py-1.5 rounded-lg bg-gray-800 hover:bg-gray-700 text-xs font-bold text-gray-200 transition">
                    Full Standings &rarr;
                </a>
                <a href="{{ route('login') }}" class="px-3 py-1.5 rounded-lg bg-gray-900 border border-gray-800 text-xs text-gray-400 hover:text-white transition">
                    Staff Login
                </a>
            </div>
        </header>

        {{-- Arena State Status Banners --}}
        @if($arenaState && $arenaState['is_jump_off'])
            <div class="mt-4 px-5 py-3 rounded-xl bg-purple-900/60 border-2 border-purple-500 flex flex-col sm:flex-row items-center justify-between gap-3 shadow-lg animate-pulse-subtle">
                <div class="flex items-center gap-3">
                    <span class="px-3 py-1 rounded-lg text-xs font-black uppercase bg-purple-500 text-white tracking-widest flex items-center gap-1.5 shadow-md">
                        <x-ts-icon icon="bolt" class="w-4 h-4" /> JUMP-OFF BOUT IN PROGRESS
                    </span>
                    <span class="text-sm font-bold text-purple-200">
                        Temporary priority fight active in arena
                    </span>
                </div>
                @if($arenaState['paused_fight'])
                    <div class="text-xs text-purple-300 font-medium">
                        On Hold: <strong class="text-white">Fight #{{ $arenaState['paused_fight']['fight_number'] }}</strong>
                        ({{ $arenaState['paused_fight']['left']['entry_name'] }} vs {{ $arenaState['paused_fight']['right']['entry_name'] }})
                    </div>
                @endif
            </div>
        @elseif($arenaState && $arenaState['is_paused'])
            <div class="mt-4 px-5 py-3 rounded-xl bg-amber-900/60 border-2 border-amber-500 flex flex-col sm:flex-row items-center justify-between gap-3 shadow-lg">
                <div class="flex items-center gap-3">
                    <span class="px-3 py-1 rounded-lg text-xs font-black uppercase bg-amber-500 text-black tracking-widest flex items-center gap-1.5 shadow-md">
                        <x-ts-icon icon="pause-circle" class="w-4 h-4" /> ARENA ON HOLD / PAUSED
                    </span>
                    <span class="text-sm font-bold text-amber-200">
                        {{ $arenaState['pause_reason'] ?: 'Fight temporarily paused by arena officials' }}
                    </span>
                </div>
                @if($arenaState['paused_fight'])
                    <div class="text-xs text-amber-300 font-medium">
                        Paused Bout: <strong class="text-white">Fight #{{ $arenaState['paused_fight']['fight_number'] }}</strong>
                    </div>
                @endif
            </div>
        @elseif($arenaState && $arenaState['is_ready_to_resume'])
            <div class="mt-4 px-5 py-3 rounded-xl bg-cyan-900/60 border-2 border-cyan-500 flex flex-col sm:flex-row items-center justify-between gap-3 shadow-lg">
                <div class="flex items-center gap-3">
                    <span class="px-3 py-1 rounded-lg text-xs font-black uppercase bg-cyan-500 text-slate-950 tracking-widest flex items-center gap-1.5 shadow-md">
                        <x-ts-icon icon="arrow-path" class="w-4 h-4" /> JUMP-OFF COMPLETED &bull; READY TO RESUME
                    </span>
                    <span class="text-sm font-bold text-cyan-200">
                        Returning to paused fight momentarily
                    </span>
                </div>
                @if($arenaState['paused_fight'])
                    <div class="text-xs text-cyan-300 font-medium">
                        Resuming: <strong class="text-white">Fight #{{ $arenaState['paused_fight']['fight_number'] }}</strong>
                    </div>
                @endif
            </div>
        @endif

        {{-- Center Arena Stage --}}
        <main class="my-6 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Main Fight Center Stage (8 Cols) --}}
            <div class="lg:col-span-8 space-y-5">
                @if($current)
                    <div class="bg-gradient-to-b from-gray-900/90 to-slate-900/90 rounded-2xl border-2 border-gray-800 p-5 sm:p-7 shadow-2xl relative overflow-hidden">
                        {{-- Fight Status Header --}}
                        <div class="flex items-center justify-between pb-4 mb-4 border-b border-gray-800">
                            <div class="flex items-center gap-3">
                                <span class="px-4 py-1.5 rounded-xl text-base sm:text-xl font-black tracking-wider bg-amber-500 text-slate-950 uppercase shadow-md">
                                    FIGHT #{{ $current['fight_number'] }}
                                </span>
                                @if($arenaState && $arenaState['is_jump_off'])
                                    <span class="px-2.5 py-1 rounded-lg text-xs font-black tracking-widest bg-purple-600 text-white uppercase border border-purple-400">
                                        JUMP-OFF
                                    </span>
                                @endif
                                <span class="text-xs sm:text-sm font-semibold uppercase text-gray-400">
                                    Match #{{ $current['match_number'] }} &bull; {{ $current['category'] }}
                                </span>
                            </div>
                            @if($current['start_time'])
                                <div class="text-xs sm:text-sm font-mono text-gray-400">
                                    Scheduled: <strong class="text-white">{{ \Carbon\Carbon::parse($current['start_time'])->format('h:i A') }}</strong>
                                </div>
                            @endif
                        </div>

                        {{-- LEFT vs RIGHT Matchup Visual --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 relative">
                            {{-- LEFT Competitor --}}
                            <div class="rounded-2xl p-5 border-2 border-emerald-500/70 bg-emerald-950/40 relative flex flex-col justify-between">
                                <div class="flex items-center justify-between mb-3">
                                    <span class="px-3 py-1 rounded-lg text-xs font-black uppercase bg-emerald-600 text-white tracking-widest">
                                        LEFT (MERON)
                                    </span>
                                    <span class="text-xs font-bold text-emerald-400 uppercase">Weight: {{ $current['left']['weight'] }}</span>
                                </div>
                                <div class="my-2">
                                    <div class="text-2xl sm:text-3xl font-black text-white leading-tight">
                                        {{ $current['left']['entry_name'] }}
                                    </div>
                                    <div class="text-sm font-semibold text-emerald-300 mt-1">
                                        {{ $current['left']['owner'] }}
                                    </div>
                                </div>
                                <div class="pt-3 border-t border-emerald-800/60 flex items-center justify-between text-xs text-emerald-200/80 font-mono">
                                    <span>Wing Band:</span>
                                    <strong class="text-white text-sm">{{ $current['left']['wing_band'] }}</strong>
                                </div>
                            </div>

                            {{-- RIGHT Competitor --}}
                            <div class="rounded-2xl p-5 border-2 border-sky-500/70 bg-sky-950/40 relative flex flex-col justify-between">
                                <div class="flex items-center justify-between mb-3">
                                    <span class="px-3 py-1 rounded-lg text-xs font-black uppercase bg-sky-600 text-white tracking-widest">
                                        RIGHT (WALA)
                                    </span>
                                    <span class="text-xs font-bold text-sky-400 uppercase">Weight: {{ $current['right']['weight'] }}</span>
                                </div>
                                <div class="my-2">
                                    <div class="text-2xl sm:text-3xl font-black text-white leading-tight">
                                        {{ $current['right']['entry_name'] }}
                                    </div>
                                    <div class="text-sm font-semibold text-sky-300 mt-1">
                                        {{ $current['right']['owner'] }}
                                    </div>
                                </div>
                                <div class="pt-3 border-t border-sky-800/60 flex items-center justify-between text-xs text-sky-200/80 font-mono">
                                    <span>Wing Band:</span>
                                    <strong class="text-white text-sm">{{ $current['right']['wing_band'] }}</strong>
                                </div>
                            </div>
                        </div>

                        {{-- If current fight has result --}}
                        @if($current['result'])
                            <div class="mt-5 p-3 rounded-xl bg-amber-500/20 border border-amber-500/40 text-center font-black text-amber-300 uppercase tracking-widest text-sm sm:text-base">
                                CERTIFIED RESULT: {{ $current['result']['winning_position'] }}
                                @if($current['result']['duration_seconds'])
                                    ({{ $current['result']['duration_seconds'] }}s)
                                @endif
                            </div>
                        @endif
                    </div>
                @else
                    <div class="p-12 text-center rounded-2xl bg-gray-900 border border-gray-800 text-gray-400">
                        <x-ts-icon icon="clock" class="w-12 h-12 mx-auto mb-2 text-gray-600" />
                        <h3 class="text-lg font-bold text-white">No Active Bouts Scheduled</h3>
                        <p class="text-xs text-gray-400 mt-1">Fights are being arranged by tournament officials.</p>
                    </div>
                @endif

                {{-- Up Next Preview / Paused Bout On Hold --}}
                @if($arenaState && $arenaState['is_jump_off'] && $arenaState['paused_fight'])
                    <div class="bg-purple-950/40 rounded-xl border border-purple-700/60 p-4 flex flex-col sm:flex-row items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="px-2.5 py-1 rounded-lg text-xs font-black uppercase bg-amber-500 text-slate-950 border border-amber-400">
                                ON HOLD (PAUSED): FIGHT #{{ $arenaState['paused_fight']['fight_number'] }}
                            </span>
                            <div class="text-sm font-bold text-gray-200">
                                <span class="text-emerald-400">{{ $arenaState['paused_fight']['left']['entry_name'] }}</span>
                                <span class="text-gray-500 font-normal">vs</span>
                                <span class="text-sky-400">{{ $arenaState['paused_fight']['right']['entry_name'] }}</span>
                            </div>
                        </div>
                        <span class="text-xs text-purple-300 uppercase font-mono font-semibold">Resumes After Jump-Off</span>
                    </div>
                @elseif($next)
                    <div class="bg-gray-900/60 rounded-xl border border-gray-800 p-4 flex flex-col sm:flex-row items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="px-2.5 py-1 rounded-lg text-xs font-black uppercase bg-gray-800 text-amber-400 border border-gray-700">
                                UP NEXT: FIGHT #{{ $next['fight_number'] }}
                            </span>
                            <div class="text-sm font-bold text-gray-200">
                                <span class="text-emerald-400">{{ $next['left']['entry_name'] }}</span>
                                <span class="text-gray-500 font-normal">vs</span>
                                <span class="text-sky-400">{{ $next['right']['entry_name'] }}</span>
                            </div>
                        </div>
                        <span class="text-xs text-gray-400 uppercase font-mono font-semibold">In Holding Coop</span>
                    </div>
                @endif
            </div>

            {{-- Live Leaderboard Rail (4 Cols) --}}
            <div class="lg:col-span-4 bg-gray-900/80 rounded-2xl border border-gray-800 p-4 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between pb-3 mb-3 border-b border-gray-800">
                        <h2 class="text-sm font-bold text-amber-400 uppercase tracking-wider flex items-center gap-1.5">
                            <x-ts-icon icon="trophy" class="w-4 h-4" /> Live Standings
                        </h2>
                        <span class="text-[11px] text-gray-400">Top Competitors</span>
                    </div>

                    <div class="divide-y divide-gray-800/80">
                        @forelse($standings as $row)
                            <div class="py-2.5 flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2.5 truncate">
                                    <span class="w-6 h-6 rounded-full flex items-center justify-center font-black text-xs {{ $row['rank'] == 1 ? 'bg-amber-400 text-slate-950' : 'bg-gray-800 text-gray-300' }}">
                                        {{ $row['rank'] }}{{ $row['is_tied'] ? '=' : '' }}
                                    </span>
                                    <div class="truncate">
                                        <div class="font-bold text-xs sm:text-sm text-gray-100 truncate">{{ $row['entry_name'] }}</div>
                                        <div class="text-[10px] text-gray-400 truncate">{{ $row['owner'] }}</div>
                                    </div>
                                </div>
                                <div class="text-right whitespace-nowrap">
                                    <div class="font-black text-sm sm:text-base text-amber-400">{{ number_format($row['points'], 1) }} pts</div>
                                    <div class="text-[10px] text-gray-400 font-mono">{{ $row['wins'] }}W-{{ $row['draws'] }}D-{{ $row['losses'] }}L</div>
                                </div>
                            </div>
                        @empty
                            <div class="py-8 text-center text-xs text-gray-500">
                                Standings will update as fights conclude.
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-gray-800 text-center">
                    <a href="{{ route('public.standings', ['derbyId' => $derbyId]) }}" class="text-xs font-bold text-amber-400 hover:text-amber-300">
                        View Complete Leaderboard &rarr;
                    </a>
                </div>
            </div>
        </main>

        {{-- Latest Certified Results Bar --}}
        @if(count($latest) > 0)
            <footer class="pt-4 border-t border-gray-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-gray-400">
                <div class="flex items-center gap-2">
                    <span class="font-bold uppercase tracking-wider text-gray-300">Recent Certified:</span>
                    <span class="px-2 py-0.5 rounded bg-emerald-950 border border-emerald-800/80 text-emerald-300 font-semibold">
                        Fight #{{ $latest[0]['match_number'] }}: 
                        {{ $latest[0]['winning_position'] === 'LEFT' ? $latest[0]['left_entry'] . ' WON' : ($latest[0]['winning_position'] === 'RIGHT' ? $latest[0]['right_entry'] . ' WON' : 'DRAW (TABLA)') }}
                        @if($latest[0]['fight_duration_seconds']) ({{ $latest[0]['fight_duration_seconds'] }}s) @endif
                    </span>
                </div>
                <div class="text-[11px] text-gray-500 flex items-center gap-2">
                    <span>Auto-syncing every 5 seconds</span>
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                </div>
            </footer>
        @endif
    @else
        <div class="flex-1 flex flex-col items-center justify-center p-8 text-center">
            <x-ts-icon icon="tv" class="w-16 h-16 text-gray-700 mb-4" />
            <h2 class="text-2xl font-black text-white">Arena Display Offline</h2>
            <p class="text-sm text-gray-400 mt-2 max-w-md">
                There are no currently published derby events broadcasting to the arena. Once an administrator enables publication, the live board will appear automatically.
            </p>
            <div class="mt-6 flex items-center gap-3">
                <a href="{{ url('/') }}" class="px-4 py-2 rounded-xl bg-gray-800 hover:bg-gray-700 text-xs font-bold text-white transition">
                    &larr; Back to Home
                </a>
                <a href="{{ route('login') }}" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-xs font-bold text-slate-950 transition">
                    Staff Login
                </a>
            </div>
        </div>
    @endif
</div>
