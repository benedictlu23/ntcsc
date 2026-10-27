<?php

use App\Models\Derby\Derby;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Services\Scoring\DerbyScoringService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use TallStackUi\Traits\Interactions;

new class extends Component
{
    use Interactions;
    use WithPagination;

    public ?int $selectedDerbyId = null;

    public string $boutFilter = 'ALL'; // ALL, UNRECORDED, PENDING, CONFIRMED

    public string $boutSearch = '';

    public int $perPage = 15;

    public function mount(?int $derbyId = null): void
    {
        if ($derbyId) {
            $this->selectedDerbyId = $derbyId;
            return;
        }

        $activeDerby = Derby::where('status', 'OPEN')
            ->orderBy('schedule', 'desc')
            ->first()
            ?? Derby::whereNotIn('status', ['CANCELLED'])
                ->orderBy('schedule', 'desc')
                ->first()
            ?? Derby::latest('schedule')->first();

        $this->selectedDerbyId = $activeDerby?->id;
    }

    public function updatedSelectedDerbyId(): void
    {
        $this->resetPage();
    }

    public function updatedBoutFilter(): void
    {
        $this->resetPage();
    }

    public function updatedBoutSearch(): void
    {
        $this->resetPage();
    }

    #[On('match-result-updated')]
    #[On('scoring-rules-updated')]
    public function refreshData(): void
    {
        // Reactive refresh
    }

    public function finalizeDerbyAction(DerbyScoringService $service): void
    {
        if (! $this->selectedDerbyId) {
            return;
        }

        try {
            $service->finalizeDerby($this->selectedDerbyId, auth()->id());
            $this->toast()->success('Derby Finalized & Locked', 'All results and championship standings are now officially locked and certified.')->send();
        } catch (\Throwable $e) {
            $this->toast()->error('Finalization Blocked', $e->getMessage())->send();
        }
    }

    #[Computed]
    public function derbies()
    {
        return Derby::where('status', 'OPEN')->orderBy('created_at', 'desc')->get();
    }

    #[Computed]
    public function summary()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        $service = app(DerbyScoringService::class);

        return $service->getScoringDashboardSummary($this->selectedDerbyId);
    }

    #[Computed]
    public function topStandings()
    {
        if (! $this->selectedDerbyId) {
            return [];
        }

        $service = app(DerbyScoringService::class);
        $standings = $service->calculateStandings($this->selectedDerbyId);

        return array_slice($standings, 0, 5);
    }

    #[Computed]
    public function latestScheduleId()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        return Schedule::where('derby_id', $this->selectedDerbyId)
            ->orderByDesc('id')
            ->value('id');
    }

    #[Computed]
    public function unrecordedMatches()
    {
        if (! $this->selectedDerbyId) {
            return collect();
        }

        $scheduleId = $this->latestScheduleId;

        $query = MatchUp::where('derby_id', $this->selectedDerbyId)
            ->where('status', 'MATCHED')
            ->whereDoesntHave('result')
            ->with([
                'matchLeft.entryDetail.entry',
                'matchRight.entryDetail.entry',
                'scheduleDetails',
            ]);

        if ($scheduleId) {
            $query->orderBy(
                ScheduleDetail::select('fight_number')
                    ->whereColumn('schedule_details.match_id', 'matches.id')
                    ->where('schedule_details.schedule_id', $scheduleId)
                    ->limit(1)
            );
        }

        return $query->orderBy('match_number')->get();
    }

    #[Computed]
    public function bouts()
    {
        if (! $this->selectedDerbyId) {
            return null;
        }

        $scheduleId = $this->latestScheduleId;

        $query = MatchUp::where('derby_id', $this->selectedDerbyId)
            ->where('status', 'MATCHED')
            ->with([
                'matchLeft.entryDetail.entry',
                'matchRight.entryDetail.entry',
                'result',
                'scheduleDetails',
            ]);

        if ($scheduleId) {
            $query->orderBy(
                ScheduleDetail::select('fight_number')
                    ->whereColumn('schedule_details.match_id', 'matches.id')
                    ->where('schedule_details.schedule_id', $scheduleId)
                    ->limit(1)
            );
        }

        $query->orderBy('match_number');

        if ($this->boutFilter === 'UNRECORDED') {
            $query->whereDoesntHave('result');
        } elseif ($this->boutFilter === 'PENDING') {
            $query->whereHas('result', fn ($q) => $q->whereIn('status', ['DRAFT', 'PENDING_CONFIRMATION', 'DISPUTED']));
        } elseif ($this->boutFilter === 'CONFIRMED') {
            $query->whereHas('result', fn ($q) => $q->where('status', 'CONFIRMED'));
        }

        if (! empty(trim($this->boutSearch))) {
            $search = trim($this->boutSearch);
            $query->where(function ($q) use ($search) {
                $q->where('match_number', 'like', "%{$search}%")
                    ->orWhereHas('matchLeft.entryDetail.entry', fn ($e) => $e->where('entry_name', 'like', "%{$search}%")->orWhere('owner', 'like', "%{$search}%"))
                    ->orWhereHas('matchRight.entryDetail.entry', fn ($e) => $e->where('entry_name', 'like', "%{$search}%")->orWhere('owner', 'like', "%{$search}%"));
            });
        }

        return $query->paginate($this->perPage);
    }
}; ?>

<div 
    x-data="{ activeId: @entangle('selectedDerbyId') }"
    x-init="
        $watch('activeId', (id, oldId) => {
            if (window.Echo && oldId) {
                window.Echo.leave('derby.' + oldId);
            }
            if (window.Echo && id) {
                window.Echo.channel('derby.' + id).listen('.DerbyScoringUpdated', () => {
                    $wire.$refresh();
                });
            }
        });
        if (window.Echo && activeId) {
            window.Echo.channel('derby.' + activeId).listen('.DerbyScoringUpdated', () => {
                $wire.$refresh();
            });
        }
    "
    class="space-y-5"
>
    {{-- Top Action Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-gray-800 p-4 rounded-xl shadow-xs border border-gray-200 dark:border-gray-700">
        <div>
            <h1 class="text-xl sm:text-2xl font-black text-gray-900 dark:text-gray-100 flex items-center gap-2">
                <x-ts-icon icon="trophy" class="w-7 h-7 text-amber-500" />
                Derby Scoring & Arena Management
            </h1>
            <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400">
                Official tournament scoring, referee result certification, and live arena monitoring.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div class="w-52 sm:w-64">
                <select wire:model.live="selectedDerbyId" class="w-full text-xs sm:text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 font-semibold focus:ring-amber-500 focus:border-amber-500">
                    @forelse($this->derbies as $d)
                        <option value="{{ $d->id }}">
                            {{ $d->title }} ({{ $d->reference }})
                        </option>
                    @empty
                        <option value="">No derbies created</option>
                    @endforelse
                </select>
            </div>

            @if($selectedDerbyId && $this->unrecordedMatches->count() > 0)
                <div class="w-48 sm:w-56">
                    <select onchange="if(this.value){ Livewire.dispatch('open-match-result-modal', { matchId: parseInt(this.value) }); this.value=''; }" class="w-full text-xs sm:text-sm rounded-lg border-emerald-500 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-200 font-bold focus:ring-emerald-500 focus:border-emerald-500">
                        <option value="">⚡ Quick Record Fight...</option>
                        @foreach($this->unrecordedMatches as $unrec)
                            @php
                                $sDetail = $unrec->scheduleDetails->firstWhere('schedule_id', $this->latestScheduleId) ?? $unrec->scheduleDetails->first();
                                $fNum = $sDetail?->fight_number ?? $unrec->match_number;
                                $lName = $unrec->matchLeft?->entryDetail?->entry?->entry_name ?? 'Left';
                                $rName = $unrec->matchRight?->entryDetail?->entry?->entry_name ?? 'Right';
                            @endphp
                            <option value="{{ $unrec->id }}">
                                Fight #{{ $fNum }}: {{ $lName }} vs {{ $rName }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if($selectedDerbyId)
                <x-ts-button sm color="primary" wire:click="$dispatch('open-scoring-rules-modal', { derbyId: {{ $selectedDerbyId }} })">
                    <x-ts-icon icon="cog-6-tooth" class="w-4 h-4 mr-1" /> Rules & Publishing
                </x-ts-button>
            @endif
        </div>
    </div>

    @if($this->summary)
        @php
            $s = $this->summary;
            $derby = $s['derby'];
            $rules = $s['rules'];
        @endphp

        {{-- Derby Status Card --}}
        <div class="bg-gradient-to-r from-slate-900 via-gray-900 to-slate-900 text-white rounded-xl p-5 shadow-sm border border-gray-800">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded text-xs font-black tracking-wider uppercase {{ $derby->status === 'OPEN' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-gray-500/20 text-gray-300' }}">
                            {{ $derby->status }}
                        </span>
                        <span class="text-xs text-gray-400 font-mono">{{ $derby->reference }}</span>
                        @if($rules->is_locked)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/40 flex items-center gap-1">
                                <x-ts-icon icon="lock-closed" class="w-3.5 h-3.5 text-amber-400" /> Locked & Finalized
                            </span>
                        @endif
                        @if($s['is_published'])
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-500/20 text-blue-300 border border-blue-500/40 flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-400 animate-pulse"></span> Published to Arena
                            </span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-gray-600/30 text-gray-400 border border-gray-600/40">
                                Private (Unpublished)
                            </span>
                        @endif
                    </div>
                    <h2 class="text-2xl font-black text-white">{{ $derby->title }}</h2>
                    <p class="text-xs text-gray-300 line-clamp-1">{{ $derby->description ?: 'No description entered.' }}</p>
                </div>

                {{-- Direct Quick Links & PDF Exports --}}
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('standings-tab', ['derbyId' => $selectedDerbyId]) }}" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 transition">
                        <x-ts-icon icon="chart-bar" class="w-4 h-4" /> Full Standings Table
                    </a>
                    <a href="{{ route('scoring.export-standings-pdf', $selectedDerbyId) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 transition">
                        <x-ts-icon icon="document-arrow-down" class="w-4 h-4 text-amber-400" /> PDF Standings
                    </a>
                    <a href="{{ route('scoring.export-results-pdf', $selectedDerbyId) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-gray-800 hover:bg-gray-700 text-gray-200 border border-gray-700 transition">
                        <x-ts-icon icon="document-text" class="w-4 h-4 text-emerald-400" /> PDF Bouts Log
                    </a>
                    @if($s['is_published'])
                        <a href="{{ url('/arena/' . $selectedDerbyId) }}" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold rounded-lg bg-sky-600 hover:bg-sky-500 text-white transition">
                            <x-ts-icon icon="tv" class="w-4 h-4" /> Open Arena Kiosk
                        </a>
                    @endif
                    @if(! $rules->is_locked && $derby->status !== 'CLOSED')
                        <x-ts-button sm color="rose" wire:click="finalizeDerbyAction" wire:confirm="Are you sure you want to finalize this derby? This will officially lock the tournament and all results.">
                            <x-ts-icon icon="lock-closed" class="w-3.5 h-3.5 mr-1" /> Finalize & Lock
                        </x-ts-button>
                    @endif
                </div>
            </div>

            {{-- Rules Bar --}}
            <div class="mt-4 pt-3 border-t border-gray-800 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-gray-400">
                <div>Win: <strong class="text-white">{{ (float) $rules->win_points }} pt</strong></div>
                <div>Draw: <strong class="text-white">{{ (float) $rules->draw_points }} pt</strong></div>
                <div>Loss: <strong class="text-white">{{ (float) $rules->loss_points }} pt</strong></div>
                <div>Tie-Breaker: <strong class="text-white">{{ str_replace('_', ' ', $rules->tie_breaker_rule) }}</strong></div>
            </div>
        </div>

        {{-- Metrics Overview Cards --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-gray-500 dark:text-gray-400">Total Fights</div>
                <div class="text-xl sm:text-2xl font-black text-gray-900 dark:text-gray-100 mt-1">{{ $s['total_matches'] }}</div>
                <div class="text-[11px] text-gray-400">{{ $s['matched_matches'] }} paired</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-emerald-600 dark:text-emerald-400">Confirmed</div>
                <div class="text-xl sm:text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ $s['confirmed_results'] }}</div>
                <div class="text-[11px] text-gray-400">{{ $s['completion_percentage'] }}% complete</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-amber-600 dark:text-amber-400">Pending</div>
                <div class="text-xl sm:text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ $s['pending_results'] }}</div>
                <div class="text-[11px] text-gray-400">awaiting certification</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-red-600 dark:text-red-400">Disputed</div>
                <div class="text-xl sm:text-2xl font-black text-red-600 dark:text-red-400 mt-1">{{ $s['disputed_results'] }}</div>
                <div class="text-[11px] text-gray-400">suspended from tally</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-gray-500 dark:text-gray-400">Unrecorded</div>
                <div class="text-xl sm:text-2xl font-black text-gray-700 dark:text-gray-300 mt-1">{{ $s['unrecorded_matches'] }}</div>
                <div class="text-[11px] text-gray-400">upcoming bouts</div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700">
                <div class="text-xs font-bold uppercase text-gray-500 dark:text-gray-400">Active Entries</div>
                <div class="text-xl sm:text-2xl font-black text-blue-600 dark:text-blue-400 mt-1">{{ $s['total_entries'] }}</div>
                <div class="text-[11px] text-gray-400">participants</div>
            </div>
        </div>

        {{-- 2-Column Split: Top Standings Leaderboard & Latest Certified Results --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            {{-- Top Standings Preview --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-xs flex flex-col justify-between">
                <div>
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <h3 class="font-bold text-sm sm:text-base text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <x-ts-icon icon="numbered-list" class="w-5 h-5 text-amber-500" />
                            Leaderboard Highlights (Top 5)
                        </h3>
                        <a href="{{ route('standings-tab', ['derbyId' => $selectedDerbyId]) }}" class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline">
                            View All ({{ $s['total_entries'] }}) &rarr;
                        </a>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @forelse($this->topStandings as $item)
                            <div class="p-3.5 flex items-center justify-between hover:bg-gray-50 dark:hover:bg-gray-700/30 transition">
                                <div class="flex items-center gap-3">
                                    <div class="w-7 h-7 rounded-full flex items-center justify-center font-black text-xs {{ $item['rank'] == 1 ? 'bg-amber-100 text-amber-800 border border-amber-300 dark:bg-amber-900/60 dark:text-amber-200 dark:border-amber-700' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' }}">
                                        {{ $item['rank'] }}
                                    </div>
                                    <div>
                                        <div class="font-bold text-xs sm:text-sm text-gray-900 dark:text-gray-100">
                                            {{ $item['entry_name'] }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $item['owner'] }} &bull; <span class="font-medium text-gray-400">{{ $item['fights_count'] }} bouts</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right">
                                    <div class="font-black text-base sm:text-lg text-amber-600 dark:text-amber-400">
                                        {{ number_format($item['points'], 1) }} <span class="text-xs font-normal text-gray-500">pts</span>
                                    </div>
                                    <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                                        <span class="text-emerald-600 dark:text-emerald-400">{{ $item['wins'] }}W</span> - 
                                        <span class="text-amber-600 dark:text-amber-400">{{ $item['draws'] }}D</span> - 
                                        <span class="text-gray-400">{{ $item['losses'] }}L</span>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-gray-500">
                                No confirmed scores recorded yet. Standings will populate as match results are certified.
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="p-3 bg-gray-50 dark:bg-gray-800/80 border-t border-gray-100 dark:border-gray-700 text-center">
                    <a href="{{ route('standings-tab', ['derbyId' => $selectedDerbyId]) }}" class="text-xs font-bold text-gray-700 dark:text-gray-300 hover:text-amber-600 dark:hover:text-amber-400">
                        Open Full Official Standings Table &rarr;
                    </a>
                </div>
            </div>

            {{-- Latest Confirmed Results Feed --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-xs flex flex-col justify-between">
                <div>
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                        <h3 class="font-bold text-sm sm:text-base text-gray-900 dark:text-gray-100 flex items-center gap-2">
                            <x-ts-icon icon="check-badge" class="w-5 h-5 text-emerald-500" />
                            Latest Certified Results
                        </h3>
                        <span class="text-xs text-gray-400 font-medium">Last 5 verified</span>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @forelse($s['latest_confirmed'] as $res)
                            @php
                                $match = $res->match;
                                $leftEntry = $match?->matchLeft?->entryDetail?->entry;
                                $rightEntry = $match?->matchRight?->entryDetail?->entry;
                            @endphp
                            <div class="p-3.5 flex items-center justify-between gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/30 transition">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-black text-xs text-gray-700 dark:text-gray-300">
                                            Fight #{{ $match?->match_number }}
                                        </span>
                                        @if($res->winning_position === 'LEFT')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-emerald-600 text-white">
                                                LEFT WON
                                            </span>
                                        @elseif($res->winning_position === 'RIGHT')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-sky-600 text-white">
                                                RIGHT WON
                                            </span>
                                        @elseif($res->winning_position === 'DRAW')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-amber-500 text-white">
                                                TABLA (DRAW)
                                            </span>
                                        @elseif($res->winning_position === 'NO_CONTEST')
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-gray-600 text-white">
                                                WALANG LABAN
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded text-[10px] font-black bg-red-600 text-white">
                                                CANSELADO
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-gray-800 dark:text-gray-200 mt-1 font-medium">
                                        <span class="{{ $res->winning_position === 'LEFT' ? 'font-bold text-emerald-600 dark:text-emerald-400' : '' }}">{{ $leftEntry?->entry_name ?? 'Left' }}</span>
                                        <span class="text-gray-400 font-normal">vs</span>
                                        <span class="{{ $res->winning_position === 'RIGHT' ? 'font-bold text-sky-600 dark:text-sky-400' : '' }}">{{ $rightEntry?->entry_name ?? 'Right' }}</span>
                                    </div>
                                </div>

                                <div class="text-right">
                                    @if($res->fight_duration_seconds)
                                        <div class="text-xs font-mono font-bold text-gray-600 dark:text-gray-300">
                                            {{ floor($res->fight_duration_seconds / 60) }}m {{ $res->fight_duration_seconds % 60 }}s
                                        </div>
                                    @endif
                                    <div class="text-[10px] text-gray-400">
                                        {{ $res->confirmed_at?->diffForHumans() ?? 'Just now' }}
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-xs text-gray-500">
                                No matches certified yet. Certified match outcomes will stream here in real time.
                            </div>
                        @endforelse
                    </div>
                </div>

                <div class="p-3 bg-gray-50 dark:bg-gray-800/80 border-t border-gray-100 dark:border-gray-700 text-center">
                    <span class="text-xs text-gray-500">
                        Results are certified by official referees and feed live standings instantly.
                    </span>
                </div>
            </div>
        </div>

        {{-- Full Bouts & Official Results Management Table --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden shadow-xs">
            <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h3 class="font-bold text-base text-gray-900 dark:text-gray-100 flex items-center gap-2">
                        <x-ts-icon icon="trophy" class="w-5 h-5 text-amber-500" />
                        Derby Bouts & Results Certification
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Select any fight below to record outcomes, submit official referee decisions, or manage certified results.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    {{-- Status Filter Pills --}}
                    <div class="inline-flex rounded-lg p-0.5 bg-gray-100 dark:bg-gray-700 text-xs font-semibold">
                        <button type="button" wire:click="$set('boutFilter', 'ALL')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'ALL' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            All ({{ $s['total_matches'] }})
                        </button>
                        <button type="button" wire:click="$set('boutFilter', 'UNRECORDED')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'UNRECORDED' ? 'bg-white dark:bg-gray-800 text-amber-600 dark:text-amber-400 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            Unrecorded ({{ $s['unrecorded_matches'] }})
                        </button>
                        <button type="button" wire:click="$set('boutFilter', 'PENDING')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'PENDING' ? 'bg-white dark:bg-gray-800 text-blue-600 dark:text-blue-400 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            Pending / Disputed ({{ $s['pending_results'] + $s['disputed_results'] }})
                        </button>
                        <button type="button" wire:click="$set('boutFilter', 'CONFIRMED')" class="px-2.5 py-1 rounded-md transition {{ $boutFilter === 'CONFIRMED' ? 'bg-white dark:bg-gray-800 text-emerald-600 dark:text-emerald-400 shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700' }}">
                            Certified ({{ $s['confirmed_results'] }})
                        </button>
                    </div>

                    {{-- Search Input --}}
                    <div class="relative w-48 sm:w-56">
                        <input type="text" wire:model.live.debounce.300ms="boutSearch" placeholder="Search fight #, entry..." class="w-full text-xs rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 pl-8 pr-3 py-1.5 focus:ring-amber-500 focus:border-amber-500">
                        <x-ts-icon icon="magnifying-glass" class="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-2.5" />
                    </div>
                </div>
            </div>

            {{-- Table --}}
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-gray-50 dark:bg-gray-750 text-gray-500 dark:text-gray-400 uppercase tracking-wider text-[11px] border-b border-gray-200 dark:border-gray-700">
                            <th class="p-3 font-bold text-center w-20">Fight #</th>
                            <th class="p-3 font-bold">Red / Meron (Left)</th>
                            <th class="p-3 font-bold text-center w-12">VS</th>
                            <th class="p-3 font-bold">Blue / Wala (Right)</th>
                            <th class="p-3 font-bold text-center w-36">Official Result</th>
                            <th class="p-3 font-bold text-center w-28">Status</th>
                            <th class="p-3 font-bold text-right pr-4 w-32">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        @if($this->bouts && $this->bouts->count() > 0)
                            @foreach($this->bouts as $bout)
                                @php
                                    $left = $bout->matchLeft?->entryDetail;
                                    $right = $bout->matchRight?->entryDetail;
                                    $leftEntry = $left?->entry;
                                    $rightEntry = $right?->entry;
                                    $result = $bout->result;
                                    $scheduleSlot = $bout->scheduleDetails->firstWhere('schedule_id', $this->latestScheduleId) ?? $bout->scheduleDetails->first();
                                @endphp
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-700/20 transition">
                                    {{-- Fight # --}}
                                    <td class="p-3 text-center">
                                        <div class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-gray-100 dark:bg-gray-700 font-black text-sm text-gray-900 dark:text-gray-100 border border-gray-200 dark:border-gray-600">
                                            {{ $scheduleSlot?->fight_number ?? $bout->match_number }}
                                        </div>
                                        @if($scheduleSlot?->start_time)
                                            <div class="text-[10px] text-gray-400 font-mono mt-0.5">
                                                {{ \Carbon\Carbon::parse($scheduleSlot->start_time)->format('g:i A') }}
                                            </div>
                                        @endif
                                    </td>

                                    {{-- Left Side --}}
                                    <td class="p-3">
                                        <div class="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5 {{ $result?->winning_position === 'LEFT' ? 'text-emerald-600 dark:text-emerald-400' : '' }}">
                                            <span class="w-2 h-2 rounded-full bg-red-500 inline-block"></span>
                                            {{ $leftEntry?->entry_name ?? 'Vacant Left' }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $leftEntry?->owner ?? 'Owner -' }}
                                            @if($left?->weight)
                                                &bull; <span class="font-mono">{{ $left->weight }}g</span>
                                            @endif
                                            @if($left?->wing_band)
                                                &bull; <span class="font-mono text-gray-400">#{{ $left->wing_band }}</span>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- VS --}}
                                    <td class="p-3 text-center text-[10px] font-black text-gray-400">
                                        VS
                                    </td>

                                    {{-- Right Side --}}
                                    <td class="p-3">
                                        <div class="font-bold text-gray-900 dark:text-gray-100 flex items-center gap-1.5 {{ $result?->winning_position === 'RIGHT' ? 'text-sky-600 dark:text-sky-400' : '' }}">
                                            <span class="w-2 h-2 rounded-full bg-blue-500 inline-block"></span>
                                            {{ $rightEntry?->entry_name ?? 'Vacant Right' }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $rightEntry?->owner ?? 'Owner -' }}
                                            @if($right?->weight)
                                                &bull; <span class="font-mono">{{ $right->weight }}g</span>
                                            @endif
                                            @if($right?->wing_band)
                                                &bull; <span class="font-mono text-gray-400">#{{ $right->wing_band }}</span>
                                            @endif
                                        </div>
                                    </td>

                                    {{-- Official Outcome --}}
                                    <td class="p-3 text-center">
                                        @if(! $result)
                                            <span class="text-gray-400 font-semibold italic text-[11px]">Not recorded</span>
                                        @elseif($result->winning_position === 'LEFT')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800">
                                                MERON (LEFT) WON
                                            </span>
                                            @if($result->fight_duration_seconds)
                                                <div class="text-[10px] text-gray-400 font-mono mt-0.5">
                                                    {{ floor($result->fight_duration_seconds / 60) }}m {{ $result->fight_duration_seconds % 60 }}s
                                                </div>
                                            @endif
                                        @elseif($result->winning_position === 'RIGHT')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300 border border-sky-300 dark:border-sky-800">
                                                WALA (RIGHT) WON
                                            </span>
                                            @if($result->fight_duration_seconds)
                                                <div class="text-[10px] text-gray-400 font-mono mt-0.5">
                                                    {{ floor($result->fight_duration_seconds / 60) }}m {{ $result->fight_duration_seconds % 60 }}s
                                                </div>
                                            @endif
                                        @elseif($result->winning_position === 'DRAW')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-300 dark:border-amber-800">
                                                TABLA (DRAW)
                                            </span>
                                        @elseif($result->winning_position === 'NO_CONTEST')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-300">
                                                WALANG LABAN
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-black bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-300 dark:border-rose-800">
                                                CANCELLED
                                            </span>
                                        @endif
                                    </td>

                                    {{-- Status --}}
                                    <td class="p-3 text-center">
                                        @if(! $result)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 dark:bg-gray-700 text-gray-500">
                                                WAITING
                                            </span>
                                        @elseif($result->status === 'CONFIRMED')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800 flex items-center justify-center gap-1">
                                                <x-ts-icon icon="check" class="w-3 h-3" /> CERTIFIED
                                            </span>
                                        @elseif($result->status === 'DISPUTED')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-800 dark:bg-red-950/60 dark:text-red-300 border border-red-300 dark:border-red-800">
                                                DISPUTED
                                            </span>
                                        @elseif($result->status === 'VOIDED')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300">
                                                VOIDED
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-300 dark:border-amber-800">
                                                {{ $result->status }}
                                            </span>
                                        @endif
                                    </td>

                                    {{-- Action --}}
                                    <td class="p-3 text-right pr-4">
                                        @if(! $result)
                                            <button type="button" wire:click="$dispatch('open-match-result-modal', { matchId: {{ $bout->id }} })" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white shadow-xs transition">
                                                <x-ts-icon icon="pencil-square" class="w-3.5 h-3.5" />
                                                Record Result
                                            </button>
                                        @else
                                            <button type="button" wire:click="$dispatch('open-match-result-modal', { matchId: {{ $bout->id }} })" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-bold bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-200 border border-gray-300 dark:border-gray-600 transition">
                                                <x-ts-icon icon="eye" class="w-3.5 h-3.5 text-gray-400" />
                                                Manage
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @else
                            <tr>
                                <td colspan="7" class="p-8 text-center text-xs text-gray-500">
                                    No fights matched the selected criteria.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if($this->bouts && $this->bouts->hasPages())
                <div class="p-3 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/80">
                    {{ $this->bouts->links() }}
                </div>
            @endif
        </div>
    @else
        <div class="p-12 text-center bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700">
            <x-ts-icon icon="trophy" class="w-12 h-12 text-gray-400 mx-auto mb-3" />
            <h3 class="text-base font-bold text-gray-800 dark:text-gray-200">No Derby Selected</h3>
            <p class="text-xs text-gray-500 mt-1">Please select an event above to view scoring metrics and official standings.</p>
        </div>
    @endif

    {{-- Embedded Modals --}}
    <livewire:scoring.scoring-rules-modal />
    <livewire:scoring.match-result-modal />
</div>
