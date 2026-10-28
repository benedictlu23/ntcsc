<?php

use App\Services\Scoring\DerbyScoringService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts.public-arena')] class extends Component
{
    #[Url]
    public ?int $derbyId = null;

    /**
     * Active display mode: 'wala', 'meron', or 'dual'.
     */
    #[Url]
    public string $side = 'wala';

    /**
     * Selected fight number. If null, automatically tracks current live fight.
     */
    #[Url]
    public ?int $fightNumber = null;

    /**
     * Whether to automatically sync with live active fights.
     */
    #[Url]
    public bool $liveSync = true;

    /**
     * Color scheme mapping: 'standard' (WALA=Red, MERON=Blue) or 'inverted' (WALA=Blue, MERON=Red).
     */
    #[Url]
    public string $colorScheme = 'standard';

    public function mount(?int $derbyId = null): void
    {
        $service = app(DerbyScoringService::class);

        if ($derbyId) {
            $this->derbyId = $derbyId;
        } elseif (! $this->derbyId) {
            $published = $service->getPublishedDerbies()->filter(fn ($d) => $d->status === 'OPEN');
            $this->derbyId = $published->first()?->id;
        }

        // Initialize fight number if not explicitly set
        if (! $this->fightNumber && $this->arenaData && isset($this->arenaData['current_fight']['fight_number'])) {
            $this->fightNumber = (int) $this->arenaData['current_fight']['fight_number'];
        }
    }

    #[Computed]
    public function arenaData(): ?array
    {
        if (! $this->derbyId) {
            return null;
        }

        $service = app(DerbyScoringService::class);

        return $service->getPublicArenaData($this->derbyId);
    }

    #[Computed]
    public function publishedDerbies()
    {
        $service = app(DerbyScoringService::class);

        return $service->getPublishedDerbies()->filter(fn ($d) => $d->status === 'OPEN')->values();
    }

    #[Computed]
    public function fightsList(): array
    {
        return $this->arenaData['fights'] ?? [];
    }

    #[Computed]
    public function activeFight(): ?array
    {
        $fights = $this->fightsList;

        if (empty($fights)) {
            return $this->arenaData['current_fight'] ?? null;
        }

        // If live sync is enabled, or fight number is not set, use current active fight
        if ($this->liveSync && isset($this->arenaData['current_fight']['fight_number'])) {
            $currentNum = (int) $this->arenaData['current_fight']['fight_number'];
            $found = collect($fights)->firstWhere('fight_number', $currentNum);
            if ($found) {
                return $found;
            }
        }

        if ($this->fightNumber) {
            $found = collect($fights)->firstWhere('fight_number', $this->fightNumber);
            if ($found) {
                return $found;
            }
        }

        return $this->arenaData['current_fight'] ?? ($fights[0] ?? null);
    }

    public function setSide(string $side): void
    {
        if (in_array($side, ['wala', 'meron', 'dual'])) {
            $this->side = $side;
        }
    }

    public function setFight(int $fightNumber): void
    {
        $this->fightNumber = $fightNumber;
        $this->liveSync = false;
    }

    public function resetToLive(): void
    {
        $this->liveSync = true;
        if (isset($this->arenaData['current_fight']['fight_number'])) {
            $this->fightNumber = (int) $this->arenaData['current_fight']['fight_number'];
        }
    }

    public function previousFight(): void
    {
        $fights = $this->fightsList;
        if (empty($fights)) {
            return;
        }

        $currentNumber = $this->activeFight['fight_number'] ?? 1;
        $prev = collect($fights)->filter(fn ($f) => $f['fight_number'] < $currentNumber)->last();

        if ($prev) {
            $this->fightNumber = (int) $prev['fight_number'];
            $this->liveSync = false;
        }
    }

    public function nextFight(): void
    {
        $fights = $this->fightsList;
        if (empty($fights)) {
            return;
        }

        $currentNumber = $this->activeFight['fight_number'] ?? 1;
        $next = collect($fights)->first(fn ($f) => $f['fight_number'] > $currentNumber);

        if ($next) {
            $this->fightNumber = (int) $next['fight_number'];
            $this->liveSync = false;
        }
    }

    public function toggleColorScheme(): void
    {
        $this->colorScheme = $this->colorScheme === 'standard' ? 'inverted' : 'standard';
    }
}; ?>

<div 
    x-data="{
        tvMode: false,
        controlsHover: false,
        isFullscreen: false,
        toggleFullscreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().then(() => {
                    this.isFullscreen = true;
                }).catch(() => {});
            } else {
                if (document.exitFullscreen) {
                    document.exitFullscreen().then(() => {
                        this.isFullscreen = false;
                    }).catch(() => {});
                }
            }
        },
        openPopup(side) {
            const url = '{{ route('gallera-monitor') }}' + '?derbyId={{ $derbyId }}&side=' + side;
            window.open(url, 'GalleraMonitor_' + side, 'width=1920,height=1080,menubar=no,toolbar=no,location=no,status=no');
        }
    }"
    x-init="
        document.addEventListener('fullscreenchange', () => {
            isFullscreen = !!document.fullscreenElement;
        });
        if (window.Echo && {{ $derbyId ? $derbyId : 'null' }}) {
            window.Echo.channel('derby.{{ $derbyId }}').listen('.DerbyScoringUpdated', () => {
                const jitter = Math.floor(Math.random() * 800);
                setTimeout(() => { $wire.$refresh(); }, jitter);
            });
        }
    "
    wire:poll.60s
    class="relative min-h-screen w-full overflow-hidden select-none bg-black text-white font-sans flex flex-col justify-between"
>
    @if($this->arenaData && $this->activeFight)
        @php
            $derby = $this->arenaData['derby'];
            $fight = $this->activeFight;
            $left = $fight['left'];
            $right = $fight['right'];
            $res = $fight['result'] ?? null;
            $isLive = $this->arenaData['current_fight'] && $this->arenaData['current_fight']['fight_number'] === $fight['fight_number'];
            $arenaState = $this->arenaData['arena_state'] ?? null;

            // Color scheme resolution:
            // Standard: WALA = Red, MERON = Blue
            // Inverted: WALA = Blue, MERON = Red
            $isStandard = $this->colorScheme === 'standard';
            $walaBgColor = $isStandard ? 'bg-gradient-to-br from-red-950 via-[#880d1e] to-[#450912]' : 'bg-gradient-to-br from-blue-950 via-[#0d3b66] to-[#041628]';
            $meronBgColor = $isStandard ? 'bg-gradient-to-br from-blue-950 via-[#0d3b66] to-[#041628]' : 'bg-gradient-to-br from-red-950 via-[#880d1e] to-[#450912]';

            $walaAccentGlow = $isStandard ? 'rgba(239, 68, 68, 0.4)' : 'rgba(59, 130, 246, 0.4)';
            $meronAccentGlow = $isStandard ? 'rgba(59, 130, 246, 0.4)' : 'rgba(239, 68, 68, 0.4)';

            $isWalaWinner = $res && $res['winning_position'] === 'LEFT';
            $isMeronWinner = $res && $res['winning_position'] === 'RIGHT';
            $isDraw = $res && $res['winning_position'] === 'DRAW';
        @endphp

        {{-- Top Floating TV Control Bar (Fades out in TV mode unless hovered) --}}
        <header 
            x-on:mouseenter="controlsHover = true" 
            x-on:mouseleave="controlsHover = false"
            :class="{ 'opacity-0 hover:opacity-100': tvMode && !controlsHover, 'opacity-100': !tvMode || controlsHover }"
            class="z-50 absolute top-0 left-0 right-0 bg-slate-950/90 backdrop-blur-md border-b border-white/10 px-4 py-2.5 transition-opacity duration-300 flex flex-wrap items-center justify-between gap-3 text-xs"
        >
            {{-- Left: Derby Branding & Status --}}
            <div class="flex items-center gap-3">
                <a href="{{ route('scoring-dashboard') }}" class="flex items-center gap-2 px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold transition">
                    <x-ts-icon icon="arrow-left" class="w-3.5 h-3.5" />
                    <span class="hidden sm:inline">Admin</span>
                </a>
                <div class="flex items-center gap-2">
                    <span class="font-black uppercase tracking-wider text-amber-400 font-mono text-sm">
                        {{ $derby['title'] }}
                    </span>
                    <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-widest bg-red-600 text-white animate-pulse">
                        MONITOR VIEW
                    </span>
                    @if($arenaState && $arenaState['is_jump_off'])
                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-widest bg-purple-600 text-white flex items-center gap-1 shadow animate-pulse">
                            <x-ts-icon icon="bolt" class="w-3 h-3" /> JUMP-OFF
                        </span>
                    @elseif($arenaState && $arenaState['is_paused'])
                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-widest bg-amber-500 text-black flex items-center gap-1 shadow">
                            <x-ts-icon icon="pause-circle" class="w-3 h-3" /> PAUSED
                        </span>
                    @elseif($arenaState && $arenaState['is_ready_to_resume'])
                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-widest bg-cyan-500 text-slate-950 flex items-center gap-1 shadow">
                            <x-ts-icon icon="arrow-path" class="w-3 h-3" /> READY TO RESUME
                        </span>
                    @endif
                    @if($this->liveSync)
                        <span class="hidden md:inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span> Live Tracking Active
                        </span>
                    @else
                        <button wire:click="resetToLive" class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-500/20 hover:bg-amber-500/30 text-amber-300 border border-amber-500/40 transition">
                            Pin: Fight #{{ $fight['fight_number'] }} (Click to Resume Live)
                        </button>
                    @endif
                </div>
            </div>

            {{-- Center: Fight Navigator & Side Mode Selectors --}}
            <div class="flex items-center gap-2">
                {{-- Fight Steppers --}}
                <div class="flex items-center bg-black/50 border border-white/15 rounded-lg overflow-hidden">
                    <button wire:click="previousFight" title="Previous Fight" class="px-2.5 py-1 hover:bg-white/15 text-gray-300 hover:text-white transition">
                        &larr; Prev
                    </button>
                    <span class="px-3 py-1 font-mono font-black text-amber-400 text-xs border-x border-white/10">
                        FIGHT #{{ $fight['fight_number'] }}
                    </span>
                    <button wire:click="nextFight" title="Next Fight" class="px-2.5 py-1 hover:bg-white/15 text-gray-300 hover:text-white transition">
                        Next &rarr;
                    </button>
                </div>

                {{-- Side Selector Pills --}}
                <div class="flex items-center bg-black/60 p-0.5 rounded-lg border border-white/15">
                    <button 
                        wire:click="setSide('wala')" 
                        class="px-3 py-1 rounded-md text-xs font-black uppercase tracking-wider transition {{ $this->side === 'wala' ? 'bg-red-600 text-white shadow-lg' : 'text-gray-400 hover:text-white' }}"
                    >
                        WALA
                    </button>
                    <button 
                        wire:click="setSide('dual')" 
                        class="px-3 py-1 rounded-md text-xs font-black uppercase tracking-wider transition {{ $this->side === 'dual' ? 'bg-purple-600 text-white shadow-lg' : 'text-gray-400 hover:text-white' }}"
                    >
                        DUAL SPLIT
                    </button>
                    <button 
                        wire:click="setSide('meron')" 
                        class="px-3 py-1 rounded-md text-xs font-black uppercase tracking-wider transition {{ $this->side === 'meron' ? 'bg-blue-600 text-white shadow-lg' : 'text-gray-400 hover:text-white' }}"
                    >
                        MERON
                    </button>
                </div>
            </div>

            {{-- Right: Dual Display Windows & TV Fullscreen Toggle --}}
            <div class="flex items-center gap-2">
                {{-- Popup Dual Monitor Triggers --}}
                <div class="hidden lg:flex items-center gap-1.5">
                    <button x-on:click="openPopup('wala')" title="Open WALA in Popout Window for HDMI 1" class="px-2 py-1 rounded bg-red-950/80 hover:bg-red-900 border border-red-700/60 text-red-200 text-[11px] font-bold flex items-center gap-1 transition">
                        <x-ts-icon icon="arrow-top-right-on-square" class="w-3 h-3" /> WALA Window
                    </button>
                    <button x-on:click="openPopup('meron')" title="Open MERON in Popout Window for HDMI 2" class="px-2 py-1 rounded bg-blue-950/80 hover:bg-blue-900 border border-blue-700/60 text-blue-200 text-[11px] font-bold flex items-center gap-1 transition">
                        <x-ts-icon icon="arrow-top-right-on-square" class="w-3 h-3" /> MERON Window
                    </button>
                </div>

                {{-- Color Swap / Invert --}}
                <button 
                    wire:click="toggleColorScheme" 
                    title="Swap Corner Theme (Red / Blue)" 
                    class="p-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-gray-300 hover:text-white transition"
                >
                    <x-ts-icon icon="arrows-right-left" class="w-4 h-4" />
                </button>

                {{-- TV Clean Mode Toggle --}}
                <button 
                    x-on:click="tvMode = !tvMode" 
                    :class="tvMode ? 'bg-amber-500 text-slate-950' : 'bg-white/10 text-gray-300 hover:text-white'"
                    class="px-2.5 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1"
                    title="Toggle TV Clean HUD (auto-hides menu)"
                >
                    <x-ts-icon icon="tv" class="w-3.5 h-3.5" />
                    <span class="hidden sm:inline" x-text="tvMode ? 'Clean HUD ON' : 'Clean HUD'"></span>
                </button>

                {{-- Fullscreen Toggle --}}
                <button 
                    x-on:click="toggleFullscreen" 
                    class="p-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white transition"
                    title="Toggle Fullscreen Arena TV"
                >
                    <x-ts-icon x-show="!isFullscreen" icon="arrows-pointing-out" class="w-4 h-4" />
                    <x-ts-icon x-show="isFullscreen" icon="arrows-pointing-in" class="w-4 h-4" />
                </button>
            </div>
        </header>

        {{-- MAIN SCOREBOARD STAGE --}}
        <main class="relative w-full flex-1 flex flex-col justify-between overflow-hidden">
            @if($this->side === 'dual')
                {{-- DUAL MONITOR / SPLIT SCREEN VIEW --}}
                <div class="relative w-full flex-1 grid grid-cols-1 lg:grid-cols-2">
                    {{-- WALA SIDE (LEFT) --}}
                    <div class="relative {{ $walaBgColor }} flex flex-col justify-between p-6 sm:p-10 lg:p-14 border-b-4 lg:border-b-0 lg:border-r-4 border-black/40 overflow-hidden">
                        {{-- Subtle Arena Watermark Accent --}}
                        <div class="pointer-events-none absolute -bottom-10 -left-10 text-[18vw] font-black text-white/5 uppercase select-none leading-none">
                            WALA
                        </div>

                        {{-- Top Header Pill --}}
                        <div class="relative z-10 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="px-4 py-1.5 rounded-xl bg-black/40 border border-white/20 text-white text-xs sm:text-sm font-black uppercase tracking-widest backdrop-blur-sm">
                                    FIGHT #{{ $fight['fight_number'] }} &bull; {{ $fight['category'] }}
                                </span>
                                @if($arenaState && $arenaState['is_jump_off'])
                                    <span class="px-3 py-1.5 rounded-xl bg-purple-600 border border-purple-400 text-white text-xs sm:text-sm font-black uppercase tracking-widest shadow-lg flex items-center gap-1 animate-pulse">
                                        <x-ts-icon icon="bolt" class="w-3.5 h-3.5" /> JUMP-OFF
                                    </span>
                                @endif
                            </div>
                            <span class="text-xs sm:text-sm font-mono font-bold text-white/70">
                                WING #{{ $left['wing_band'] }}
                            </span>
                        </div>

                        {{-- Center Core: WALA Label + Tilted Banner + Owner Subtitle --}}
                        <div class="relative z-10 text-center my-auto py-8">
                            {{-- Large Prominent Side Label --}}
                            <h1 class="text-6xl sm:text-7xl md:text-8xl lg:text-9xl xl:text-[10rem] font-black tracking-widest text-white uppercase leading-none drop-shadow-[0_12px_24px_rgba(0,0,0,0.85)]">
                                WALA
                            </h1>

                            {{-- Tilted Slanted White Background Banner Box --}}
                            <div class="my-5 sm:my-8 inline-block max-w-[95%]">
                                <div class="transform -skew-x-12 bg-white text-black px-6 py-3 sm:px-10 sm:py-5 lg:px-14 lg:py-6 shadow-[0_20px_50px_rgba(0,0,0,0.8)] border-4 border-white transition-all">
                                    <div class="transform skew-x-12 font-black uppercase text-xl sm:text-3xl md:text-4xl lg:text-5xl xl:text-6xl tracking-tight text-center truncate">
                                        {{ $left['entry_name'] }}
                                    </div>
                                </div>
                            </div>

                            {{-- Owner / Handler Subtitle --}}
                            <div class="text-amber-300 font-extrabold uppercase tracking-widest text-base sm:text-xl md:text-2xl lg:text-3xl drop-shadow-[0_4px_10px_rgba(0,0,0,0.9)] flex items-center justify-center gap-2">
                                <span class="text-xs sm:text-sm font-semibold text-amber-200/70 border-r border-amber-400/40 pr-2">OWNER</span>
                                <span>{{ $left['owner'] }}</span>
                            </div>

                            {{-- Outcome Overlay if Decided --}}
                            @if($isWalaWinner)
                                <div class="mt-6 inline-flex items-center gap-2 px-6 py-2 rounded-full bg-emerald-500 text-slate-950 font-black text-lg sm:text-xl uppercase tracking-wider shadow-2xl animate-bounce">
                                    <x-ts-icon icon="trophy" class="w-6 h-6" /> WINNER
                                </div>
                            @elseif($isDraw)
                                <div class="mt-6 inline-flex items-center gap-2 px-6 py-2 rounded-full bg-amber-500 text-slate-950 font-black text-lg sm:text-xl uppercase tracking-wider shadow-2xl">
                                    DRAW (TABLA)
                                </div>
                            @endif
                        </div>

                        {{-- Bottom Fighter Stats Bar --}}
                        <div class="relative z-10 bg-black/40 backdrop-blur-md rounded-2xl border border-white/15 p-3 sm:p-4 flex items-center justify-around text-center">
                            <div>
                                <div class="text-[10px] sm:text-xs text-gray-400 uppercase font-bold tracking-wider">Weight</div>
                                <div class="text-sm sm:text-lg md:text-xl font-black font-mono text-white">{{ $left['weight'] }}g</div>
                            </div>
                            <div class="w-px h-8 bg-white/10"></div>
                            <div>
                                <div class="text-[10px] sm:text-xs text-gray-400 uppercase font-bold tracking-wider">Wing Band</div>
                                <div class="text-sm sm:text-lg md:text-xl font-black font-mono text-amber-400">{{ $left['wing_band'] }}</div>
                            </div>
                            <div class="w-px h-8 bg-white/10"></div>
                            <div>
                                <div class="text-[10px] sm:text-xs text-gray-400 uppercase font-bold tracking-wider">Leg Band</div>
                                <div class="text-sm sm:text-lg md:text-xl font-black font-mono text-white">{{ $left['leg_band'] ?? '-' }}</div>
                            </div>
                        </div>
                    </div>

                    {{-- MERON SIDE (RIGHT) --}}
                    <div class="relative {{ $meronBgColor }} flex flex-col justify-between p-6 sm:p-10 lg:p-14 overflow-hidden">
                        {{-- Subtle Arena Watermark Accent --}}
                        <div class="pointer-events-none absolute -bottom-10 -right-10 text-[18vw] font-black text-white/5 uppercase select-none leading-none">
                            MERON
                        </div>

                        {{-- Top Header Pill --}}
                        <div class="relative z-10 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="px-4 py-1.5 rounded-xl bg-black/40 border border-white/20 text-white text-xs sm:text-sm font-black uppercase tracking-widest backdrop-blur-sm">
                                    FIGHT #{{ $fight['fight_number'] }} &bull; {{ $fight['category'] }}
                                </span>
                                @if($arenaState && $arenaState['is_jump_off'])
                                    <span class="px-3 py-1.5 rounded-xl bg-purple-600 border border-purple-400 text-white text-xs sm:text-sm font-black uppercase tracking-widest shadow-lg flex items-center gap-1 animate-pulse">
                                        <x-ts-icon icon="bolt" class="w-3.5 h-3.5" /> JUMP-OFF
                                    </span>
                                @endif
                            </div>
                            <span class="text-xs sm:text-sm font-mono font-bold text-white/70">
                                WING #{{ $right['wing_band'] }}
                            </span>
                        </div>

                        {{-- Center Core: MERON Label + Tilted Banner + Owner Subtitle --}}
                        <div class="relative z-10 text-center my-auto py-8">
                            {{-- Large Prominent Side Label --}}
                            <h1 class="text-6xl sm:text-7xl md:text-8xl lg:text-9xl xl:text-[10rem] font-black tracking-widest text-white uppercase leading-none drop-shadow-[0_12px_24px_rgba(0,0,0,0.85)]">
                                MERON
                            </h1>

                            {{-- Tilted Slanted White Background Banner Box --}}
                            <div class="my-5 sm:my-8 inline-block max-w-[95%]">
                                <div class="transform -skew-x-12 bg-white text-black px-6 py-3 sm:px-10 sm:py-5 lg:px-14 lg:py-6 shadow-[0_20px_50px_rgba(0,0,0,0.8)] border-4 border-white transition-all">
                                    <div class="transform skew-x-12 font-black uppercase text-xl sm:text-3xl md:text-4xl lg:text-5xl xl:text-6xl tracking-tight text-center truncate">
                                        {{ $right['entry_name'] }}
                                    </div>
                                </div>
                            </div>

                            {{-- Owner / Handler Subtitle --}}
                            <div class="text-amber-300 font-extrabold uppercase tracking-widest text-base sm:text-xl md:text-2xl lg:text-3xl drop-shadow-[0_4px_10px_rgba(0,0,0,0.9)] flex items-center justify-center gap-2">
                                <span class="text-xs sm:text-sm font-semibold text-amber-200/70 border-r border-amber-400/40 pr-2">OWNER</span>
                                <span>{{ $right['owner'] }}</span>
                            </div>

                            {{-- Outcome Overlay if Decided --}}
                            @if($isMeronWinner)
                                <div class="mt-6 inline-flex items-center gap-2 px-6 py-2 rounded-full bg-emerald-500 text-slate-950 font-black text-lg sm:text-xl uppercase tracking-wider shadow-2xl animate-bounce">
                                    <x-ts-icon icon="trophy" class="w-6 h-6" /> WINNER
                                </div>
                            @elseif($isDraw)
                                <div class="mt-6 inline-flex items-center gap-2 px-6 py-2 rounded-full bg-amber-500 text-slate-950 font-black text-lg sm:text-xl uppercase tracking-wider shadow-2xl">
                                    DRAW (TABLA)
                                </div>
                            @endif
                        </div>

                        {{-- Bottom Fighter Stats Bar --}}
                        <div class="relative z-10 bg-black/40 backdrop-blur-md rounded-2xl border border-white/15 p-3 sm:p-4 flex items-center justify-around text-center">
                            <div>
                                <div class="text-[10px] sm:text-xs text-gray-400 uppercase font-bold tracking-wider">Weight</div>
                                <div class="text-sm sm:text-lg md:text-xl font-black font-mono text-white">{{ $right['weight'] }}g</div>
                            </div>
                            <div class="w-px h-8 bg-white/10"></div>
                            <div>
                                <div class="text-[10px] sm:text-xs text-gray-400 uppercase font-bold tracking-wider">Wing Band</div>
                                <div class="text-sm sm:text-lg md:text-xl font-black font-mono text-amber-400">{{ $right['wing_band'] }}</div>
                            </div>
                            <div class="w-px h-8 bg-white/10"></div>
                            <div>
                                <div class="text-[10px] sm:text-xs text-gray-400 uppercase font-bold tracking-wider">Leg Band</div>
                                <div class="text-sm sm:text-lg md:text-xl font-black font-mono text-white">{{ $right['leg_band'] ?? '-' }}</div>
                            </div>
                        </div>
                    </div>

                    {{-- Center "VS" Broadcast Badge --}}
                    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 z-30 hidden lg:flex flex-col items-center justify-center pointer-events-none">
                        <div class="w-16 h-16 rounded-full bg-slate-950 border-4 border-amber-400 shadow-[0_0_35px_rgba(251,191,36,0.6)] flex items-center justify-center text-amber-400 font-black text-xl italic tracking-tighter">
                            VS
                        </div>
                    </div>
                </div>

            @else
                {{-- SINGLE MONITOR VIEW (DEDICATED FULLSCREEN WALA OR MERON DISPLAY) --}}
                @php
                    $isWalaView = $this->side === 'wala';
                    $sideLabel = $isWalaView ? 'WALA' : 'MERON';
                    $bgGradient = $isWalaView ? $walaBgColor : $meronBgColor;
                    $entry = $isWalaView ? $left : $right;
                    $winnerCheck = $isWalaView ? $isWalaWinner : $isMeronWinner;
                @endphp

                <div class="relative w-full flex-1 {{ $bgGradient }} flex flex-col justify-between p-6 sm:p-12 md:p-16 lg:p-20 overflow-hidden">
                    {{-- Atmospheric Deep Arena Radial Glow Overlay --}}
                    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(255,255,255,0.08)_0,transparent_70%)]"></div>

                    {{-- Giant Translucent Background Watermark --}}
                    <div class="pointer-events-none absolute -bottom-16 sm:-bottom-24 left-1/2 -translate-x-1/2 text-[26vw] font-black text-white/[0.04] uppercase select-none leading-none tracking-widest">
                        {{ $sideLabel }}
                    </div>

                    {{-- Top Arena Header HUD --}}
                    <div class="relative z-10 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span class="px-5 py-2 rounded-2xl bg-black/50 border border-white/20 text-white text-sm sm:text-base md:text-lg font-black uppercase tracking-widest backdrop-blur-md shadow-xl">
                                FIGHT #{{ $fight['fight_number'] }}
                            </span>
                            @if($arenaState && $arenaState['is_jump_off'])
                                <span class="px-4 py-2 rounded-2xl bg-purple-600 border border-purple-400 text-white text-xs sm:text-sm md:text-base font-black uppercase tracking-widest flex items-center gap-1.5 shadow-xl animate-pulse">
                                    <x-ts-icon icon="bolt" class="w-4 h-4" /> JUMP-OFF
                                </span>
                            @endif
                            <span class="px-4 py-2 rounded-2xl bg-black/30 border border-white/10 text-amber-300 text-xs sm:text-sm font-bold uppercase tracking-wider backdrop-blur-sm">
                                {{ $fight['category'] }}
                            </span>
                            @if($isLive)
                                <span class="px-3 py-1.5 rounded-xl bg-red-600 text-white text-xs font-black uppercase tracking-wider flex items-center gap-1.5 shadow-lg animate-pulse">
                                    <span class="w-2 h-2 rounded-full bg-white"></span> LIVE IN PIT
                                </span>
                            @endif
                        </div>

                        <div class="text-right">
                            <div class="text-xs sm:text-sm font-mono text-white/70 uppercase">DERBY TOURNAMENT</div>
                            <div class="text-sm sm:text-lg font-black text-white uppercase tracking-tight">{{ $derby['title'] }}</div>
                        </div>
                    </div>

                    {{-- CENTER CORE HERO STACK: WALA/MERON + SLANTED WHITE BANNER + OWNER --}}
                    <div class="relative z-10 text-center my-auto py-6 sm:py-12 flex flex-col items-center justify-center">
                        {{-- 1. Main Side Label: WALA or MERON --}}
                        <div class="relative inline-block">
                            <h1 class="text-7xl sm:text-9xl md:text-[11rem] lg:text-[13rem] xl:text-[16rem] font-black tracking-widest text-white uppercase leading-none select-none drop-shadow-[0_20px_35px_rgba(0,0,0,0.9)] filter">
                                {{ $sideLabel }}
                            </h1>
                        </div>

                        {{-- 2. Entry Name Banner: Tilted/Slanted White Box with Bold Black Text --}}
                        <div class="my-6 sm:my-10 max-w-[96%] w-full flex justify-center">
                            <div class="transform -skew-x-12 bg-white text-black px-8 py-5 sm:px-16 sm:py-8 md:px-24 md:py-10 shadow-[0_25px_60px_rgba(0,0,0,0.8)] border-4 sm:border-8 border-white inline-block max-w-full transition-transform hover:scale-[1.01] duration-300">
                                <div class="transform skew-x-12 font-black uppercase text-2xl sm:text-5xl md:text-6xl lg:text-7xl xl:text-8xl tracking-tight text-center truncate">
                                    {{ $entry['entry_name'] }}
                                </div>
                            </div>
                        </div>

                        {{-- 3. Owner / Handler Subtitle: Elegant Gold Font --}}
                        <div class="text-amber-300 font-black uppercase tracking-widest text-xl sm:text-3xl md:text-4xl lg:text-5xl drop-shadow-[0_6px_14px_rgba(0,0,0,0.95)] flex items-center justify-center gap-3">
                            <span class="text-xs sm:text-base md:text-lg font-semibold text-amber-200/80 uppercase border-r-2 border-amber-400/50 pr-4">OWNER</span>
                            <span>{{ $entry['owner'] }}</span>
                        </div>

                        {{-- 4. Result Outcome Badge (If fight has been finalized) --}}
                        @if($winnerCheck)
                            <div class="mt-8 inline-flex items-center gap-3 px-8 py-3 rounded-full bg-emerald-500 text-slate-950 font-black text-xl sm:text-3xl uppercase tracking-wider shadow-[0_15px_40px_rgba(16,185,129,0.7)] animate-bounce">
                                <x-ts-icon icon="trophy" class="w-8 h-8 sm:w-10 sm:h-10" /> WINNER
                                @if(isset($res['duration_seconds']) && $res['duration_seconds'] > 0)
                                    <span class="text-sm sm:text-lg font-mono opacity-80">({{ floor($res['duration_seconds'] / 60) }}m {{ $res['duration_seconds'] % 60 }}s)</span>
                                @endif
                            </div>
                        @elseif($isDraw)
                            <div class="mt-8 inline-flex items-center gap-3 px-8 py-3 rounded-full bg-amber-500 text-slate-950 font-black text-xl sm:text-3xl uppercase tracking-wider shadow-[0_15px_40px_rgba(245,158,11,0.7)]">
                                DRAW (TABLA)
                            </div>
                        @endif
                    </div>

                    {{-- BOTTOM VITAL STATS FOOTER BAR --}}
                    <div class="relative z-10 w-full max-w-5xl mx-auto bg-black/50 backdrop-blur-xl rounded-3xl border border-white/20 p-4 sm:p-6 shadow-2xl flex items-center justify-around text-center">
                        <div class="flex-1">
                            <div class="text-xs sm:text-sm md:text-base text-gray-300 uppercase font-black tracking-wider">Weight</div>
                            <div class="text-lg sm:text-2xl md:text-3xl font-black font-mono text-white mt-0.5">{{ $entry['weight'] }}g</div>
                        </div>
                        <div class="w-px h-10 sm:h-12 bg-white/15"></div>
                        <div class="flex-1">
                            <div class="text-xs sm:text-sm md:text-base text-gray-300 uppercase font-black tracking-wider">Wing Band</div>
                            <div class="text-lg sm:text-2xl md:text-3xl font-black font-mono text-amber-400 mt-0.5">{{ $entry['wing_band'] }}</div>
                        </div>
                        <div class="w-px h-10 sm:h-12 bg-white/15"></div>
                        <div class="flex-1">
                            <div class="text-xs sm:text-sm md:text-base text-gray-300 uppercase font-black tracking-wider">Leg Band</div>
                            <div class="text-lg sm:text-2xl md:text-3xl font-black font-mono text-white mt-0.5">{{ $entry['leg_band'] ?? '-' }}</div>
                        </div>
                        @if($fight['start_time'])
                            <div class="w-px h-10 sm:h-12 bg-white/15 hidden sm:block"></div>
                            <div class="flex-1 hidden sm:block">
                                <div class="text-xs sm:text-sm md:text-base text-gray-300 uppercase font-black tracking-wider">Schedule</div>
                                <div class="text-lg sm:text-2xl md:text-3xl font-black font-mono text-white mt-0.5">
                                    {{ \Carbon\Carbon::parse($fight['start_time'])->format('h:i A') }}
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </main>

    @else
        {{-- EMPTY STATE (NO DERBY PUBLISHED OR ACTIVE FIGHT) --}}
        <div class="min-h-screen flex flex-col items-center justify-center p-8 text-center bg-gradient-to-br from-slate-950 via-slate-900 to-black">
            <div class="w-20 h-20 rounded-3xl bg-red-600/20 border-2 border-red-500/40 flex items-center justify-center text-red-500 mb-6 shadow-2xl">
                <x-ts-icon icon="tv" class="w-10 h-10" />
            </div>
            <h1 class="text-3xl sm:text-5xl font-black uppercase text-white tracking-tight mb-3">
                Gallera Monitor Standby
            </h1>
            <p class="text-sm sm:text-base text-gray-400 max-w-md mx-auto mb-8">
                No active fights or published derby schedule found. Matches will appear here automatically when queued by the pit manager.
            </p>
            <div class="flex flex-wrap items-center justify-center gap-3">
                <a href="{{ route('scoring-dashboard') }}" class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-sm uppercase transition shadow-lg">
                    Go to Scoring Dashboard &rarr;
                </a>
                <a href="{{ url('/') }}" class="px-5 py-2.5 rounded-xl bg-gray-800 hover:bg-gray-700 text-white font-bold text-sm transition">
                    Public Portal
                </a>
            </div>
        </div>
    @endif
</div>
